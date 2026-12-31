<?php

namespace App\Services;

use App\Enums\Purpose;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Jobs\RequestPasswordReset;
use App\Jobs\SendSecurityMail;
use App\Models\AuthSession;
use App\Models\SecurityToken;
use App\Models\Tenant;
use App\Models\User;
use Closure;

class AuthService
{
    public function __construct(
        private SessionService $sessions,
        private TwoFactorService $twoFactor,
        private AccountService $accounts,
    ) {}

    /** @return array<string, mixed> */
    public function login(string $slug, string $email, string $password): array
    {
        $key = Throttle::accountKey($slug, $email);
        $user = $this->findUser($slug, $email);
        Audit::subject($user);
        Throttle::password($key);

        if (! Passwords::check($password, $user?->password)) {
            throw new ApiException(401, 'INVALID_CREDENTIALS', 'Identifiants incorrects.');
        }
        Throttle::passwordAccepted($key);
        AccessPolicy::assertUser($user);

        if ($user->needsTwoFactor()) {
            return ['two_factor_required' => true] + $this->twoFactor->challenge($user, Purpose::TwoFactorLogin);
        }

        return ['two_factor_required' => false] + Tx::run(function () use ($user) {
            // Relu sous verrou : une suspension simultanée ne doit pas laisser passer la connexion.
            $user = User::lockForUpdate()->findOrFail($user->id);
            AccessPolicy::assertUser($user);

            return $this->sessions->open($user, false);
        });
    }

    /** @return array<string, mixed> */
    public function verifyLoginOtp(string $challenge, string $otp): array
    {
        return $this->twoFactor->verify($challenge, $otp, Purpose::TwoFactorLogin, null, function (User $user) {
            AccessPolicy::assertUser($user);

            return $this->sessions->open($user, true);
        });
    }

    public function activate(string $token, string $password): void
    {
        $this->consume($token, Purpose::Invitation, function (User $user) use ($password) {
            if ($user->status !== UserStatus::Pending) {
                throw ApiException::forbidden('ACCOUNT_INACTIVE', 'Ce compte ne peut pas être activé.');
            }
            AccessPolicy::assertTenant($user->tenant);
            $user->update([
                'password' => $password,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
                'activated_at' => now(),
            ]);
            Audit::log('ACCOUNT_ACTIVATED', $user, $user);
        });
    }

    public function forgotPassword(string $email): void
    {
        Throttle::hit('forgot-ip:'.request()->ip(), config('lesnormes.limits.password_per_ip'));
        Throttle::hit('forgot:'.hash('sha256', $email), config('lesnormes.limits.forgot_per_account'));
        RequestPasswordReset::dispatch($email, request()->ip());
    }

    /** Exécuté par la file d'attente, voir RequestPasswordReset. */
    public function sendPasswordReset(string $email, ?string $ip): void
    {
        // Un email n'est unique que par entreprise : s'il a plusieurs comptes, chacun reçoit son propre lien.
        $users = User::with('tenant')->where('email', $email)->get()
            ->filter(fn (User $user) => $user->isActive() && AccessPolicy::tenantIsUsable($user->tenant));

        Tx::run(function () use ($users, $ip) {
            foreach ($users as $user) {
                $this->accounts->issueToken($user, Purpose::PasswordReset, config('lesnormes.password_reset_ttl'), 'password_reset');
                Audit::log('PASSWORD_RESET_REQUESTED', $user, ip: $ip);
            }
        });
    }

    public function resetPassword(string $token, string $password): void
    {
        $this->consume($token, Purpose::PasswordReset, function (User $user) use ($password) {
            if (! $user->isActive()) {
                throw $this->invalidToken();
            }
            $this->storePassword($user, $password, 'PASSWORD_RESET');
        });
    }

    public function changePassword(User $user, AuthSession $session, string $current, string $new): void
    {
        Throttle::reauthenticate($user, $current);
        if ($user->needsTwoFactor()
            && ! $session->two_factor_verified_at?->isAfter(now()->subSeconds(config('lesnormes.otp.recent')))) {
            throw ApiException::forbidden('RECENT_TWO_FACTOR_REQUIRED', 'Reconnectez-vous avec un code de vérification avant de changer de mot de passe.');
        }
        Tx::run(function () use ($user, $session, $new) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $this->storePassword($user, $new, 'PASSWORD_CHANGED', $session->id);
        });
    }

    private function storePassword(User $user, string $password, string $event, ?string $keepSession = null): void
    {
        $user->update(['password' => $password]);
        $this->sessions->revokeAll($user, $event, $keepSession);
        $this->sessions->revokeTokens($user, Purpose::PasswordReset);
        Audit::log($event, $user, $user);
        SendSecurityMail::dispatch($user->id, 'password_changed');
    }

    /** Consomme un jeton à usage unique sous verrou : une seconde utilisation, même simultanée, échoue. */
    private function consume(string $secret, Purpose $purpose, Closure $action): void
    {
        Throttle::hit('token-ip:'.request()->ip(), config('lesnormes.limits.password_per_ip'));
        Tx::run(function () use ($secret, $purpose, $action) {
            $found = SecurityToken::where('token_hash', Secrets::hash($secret))->where('purpose', $purpose)->first(['id', 'user_id']);
            if ($found === null) {
                throw $this->invalidToken();
            }
            $user = User::lockForUpdate()->findOrFail($found->user_id);
            Audit::subject($user);
            $token = SecurityToken::lockForUpdate()->findOrFail($found->id);
            if (! $token->isUsable()) {
                throw $this->invalidToken();
            }
            $action($user);
            $token->update(['used_at' => now()]);
        });
    }

    private function findUser(string $slug, string $email): ?User
    {
        $tenant = Tenant::where('slug', $slug)->first();

        return $tenant?->users()->with('tenant', 'role')->where('email', $email)->first();
    }

    private function invalidToken(): ApiException
    {
        return new ApiException(401, 'INVALID_TOKEN', 'Lien invalide, expiré ou déjà utilisé.');
    }
}
