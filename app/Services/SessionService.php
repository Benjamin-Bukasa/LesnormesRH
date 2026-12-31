<?php

namespace App\Services;

use App\Enums\Purpose;
use App\Exceptions\ApiException;
use App\Models\AuthSession;
use App\Models\OtpChallenge;
use App\Models\RefreshToken;
use App\Models\SecurityToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

class SessionService
{
    /** @return array<string, mixed> jetons définitifs */
    public function open(User $user, bool $twoFactorVerified): array
    {
        $session = AuthSession::create([
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'ip_address' => request()->ip(),
            'user_agent' => Audit::userAgent(),
            'two_factor_verified_at' => $twoFactorVerified ? now() : null,
        ]);
        $user->update(['last_login_at' => now()]);
        Audit::log('LOGIN', $user, $user);

        return $this->tokens($session);
    }

    /** @return array<string, mixed> */
    public function refresh(string $refreshToken): array
    {
        return Tx::run(function () use ($refreshToken) {
            $token = RefreshToken::where('token_hash', Secrets::hash($refreshToken))->first();
            if ($token === null) {
                return $this->invalidRefresh();
            }
            $session = AuthSession::lockForUpdate()->findOrFail($token->session_id);
            $token = RefreshToken::lockForUpdate()->findOrFail($token->id);
            $user = $session->user;
            Audit::subject($user);

            if ($session->revoked_at !== null) {
                return $this->invalidRefresh();
            }
            if ($token->used_at !== null) {
                // Ancien jeton rejoué : vol probable, toute la session est fermée.
                $this->revoke($session, 'REFRESH_REUSE');
                Audit::log('REFRESH_TOKEN_REUSED', $user, null, Audit::FAILURE);

                return $this->invalidRefresh();
            }
            if ($token->expires_at->isPast()) {
                return $this->invalidRefresh();
            }
            AccessPolicy::assertUser($user);
            AccessPolicy::assertSessionTwoFactor($user, $session);
            $token->update(['used_at' => now()]);

            return $this->tokens($session);
        });
    }

    public function logout(string $refreshToken, ?string $bearer): void
    {
        $claims = $bearer === null ? null : $this->decode($bearer);
        Tx::run(function () use ($refreshToken, $claims) {
            $token = RefreshToken::where('token_hash', Secrets::hash($refreshToken))->first();
            $session = $token ? AuthSession::lockForUpdate()->find($token->session_id) : null;
            if ($session === null || $session->revoked_at !== null || $token->expires_at->isPast()
                || $token->fresh()->used_at !== null
                || ($claims && ($claims->sub !== $session->user_id || $claims->tid !== $session->tenant_id))) {
                throw $this->invalidRefresh();
            }
            $this->revoke($session, 'LOGOUT');
            Audit::log('LOGOUT', $session->user, $session->user);
        });
    }

    /** Compte désigné par un jeton signé par nous, sans autre contrôle : sert seulement à compter les requêtes. */
    public function claimedUserId(?string $jwt): ?string
    {
        try {
            return $jwt === null ? null : $this->decode($jwt)->sub;
        } catch (ApiException) {
            return null;
        }
    }

    /** Valide un access token et l'état actuel de la session, du compte et de l'entreprise. */
    public function authenticate(string $jwt): AuthSession
    {
        $claims = $this->decode($jwt);
        $session = AuthSession::with('user.tenant', 'user.role')->find($claims->sid);
        if ($session === null || $session->revoked_at !== null
            || $session->user_id !== $claims->sub || $session->tenant_id !== $claims->tid) {
            throw ApiException::unauthenticated();
        }
        Audit::subject($session->user);
        AccessPolicy::assertUser($session->user);
        AccessPolicy::assertSessionTwoFactor($session->user, $session);

        return $session;
    }

    public function revoke(AuthSession $session, string $reason): void
    {
        $session->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
        OtpChallenge::where('session_id', $session->id)->whereNull('consumed_at')->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function revokeAll(User $user, string $reason, ?string $exceptSessionId = null): void
    {
        AuthSession::where('user_id', $user->id)->whereNull('revoked_at')
            ->when($exceptSessionId, fn ($q) => $q->whereKeyNot($exceptSessionId))
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
        // Les challenges en cours permettraient d'ouvrir une session : ils tombent aussi.
        OtpChallenge::where('user_id', $user->id)->whereNull('consumed_at')->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /** Suspension d'une entreprise : toutes ses sessions et vérifications en cours tombent. */
    public function revokeTenant(string $tenantId, string $reason): void
    {
        AuthSession::where('tenant_id', $tenantId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
        OtpChallenge::where('tenant_id', $tenantId)->whereNull('consumed_at')->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function revokeTokens(User $user, Purpose $purpose): void
    {
        SecurityToken::where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function invalidRefresh(): ApiException
    {
        return new ApiException(401, 'INVALID_REFRESH_TOKEN', 'Session invalide ou expirée.');
    }

    /** @return array<string, mixed> */
    private function tokens(AuthSession $session): array
    {
        $refresh = Secrets::token();
        RefreshToken::create([
            'session_id' => $session->id,
            'token_hash' => Secrets::hash($refresh),
            'expires_at' => now()->addSeconds(config('lesnormes.refresh_ttl'))
                ->min($session->created_at->addSeconds(config('lesnormes.session_max_ttl'))),
        ]);
        $now = now()->timestamp;
        $ttl = config('lesnormes.jwt.ttl');

        return [
            'access_token' => JWT::encode([
                'iss' => config('lesnormes.jwt.issuer'),
                'aud' => config('lesnormes.jwt.audience'),
                'sub' => $session->user_id,
                'tid' => $session->tenant_id,
                'sid' => $session->id,
                'jti' => (string) Str::uuid(),
                'iat' => $now,
                'nbf' => $now,
                'exp' => $now + $ttl,
            ], Secrets::key('jwt'), 'HS256'),
            'refresh_token' => $refresh,
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
        ];
    }

    private function decode(string $jwt): stdClass
    {
        try {
            JWT::$timestamp = now()->timestamp;
            $claims = JWT::decode($jwt, new Key(Secrets::key('jwt'), 'HS256'));
        } catch (Throwable) {
            throw ApiException::unauthenticated();
        }
        if (($claims->iss ?? null) !== config('lesnormes.jwt.issuer')
            || ($claims->aud ?? null) !== config('lesnormes.jwt.audience')
            || ! isset($claims->sub, $claims->tid, $claims->sid, $claims->exp)) {
            throw ApiException::unauthenticated();
        }

        return $claims;
    }
}
