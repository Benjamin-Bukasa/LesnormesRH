<?php

namespace App\Services;

use App\Enums\Purpose;
use App\Exceptions\ApiException;
use App\Jobs\SendSecurityMail;
use App\Models\AuthSession;
use App\Models\OtpChallenge;
use App\Models\User;
use Closure;

class TwoFactorService
{
    /** @return array{challenge_token: string, expires_in: int} */
    public function challenge(User $user, Purpose $purpose, ?AuthSession $session = null): array
    {
        $this->assertNotLocked($user);
        $this->countSend($user);

        return Tx::run(function () use ($user, $purpose, $session) {
            User::lockForUpdate()->findOrFail($user->id);
            OtpChallenge::where('user_id', $user->id)->where('purpose', $purpose)
                ->whereNull('consumed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $token = Secrets::token();
            $challenge = new OtpChallenge([
                'user_id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'session_id' => $session?->id,
                'purpose' => $purpose,
                'token_hash' => Secrets::hash($token),
                'hard_expires_at' => now()->addSeconds(config('lesnormes.otp.challenge_max_ttl')),
            ]);
            $challenge->id = $challenge->newUniqueId();
            $this->sendCode($challenge, $user);

            return ['challenge_token' => $token, 'expires_in' => config('lesnormes.otp.ttl')];
        });
    }

    /** @return array{expires_in: int, resend_available_in: int} */
    public function resend(string $token): array
    {
        return Tx::run(function () use ($token) {
            [$challenge, $user] = $this->lock($token);
            if (! $challenge?->isUsable() || ! $user->isActive()) {
                throw $this->invalidChallenge();
            }
            $this->assertNotLocked($user);
            $wait = config('lesnormes.otp.resend_delay') - (int) $challenge->last_sent_at->diffInSeconds(now(), true);
            if ($wait > 0) {
                throw ApiException::tooMany($wait, 'OTP_RESEND_TOO_SOON');
            }
            $this->countSend($user);
            $this->sendCode($challenge, $user);
            Audit::log('OTP_RESENT', $user, $user, context: ['purpose' => $challenge->purpose->value]);

            return [
                'expires_in' => (int) now()->diffInSeconds($challenge->expires_at),
                'resend_available_in' => config('lesnormes.otp.resend_delay'),
            ];
        });
    }

    /**
     * Vérifie et consomme l'OTP, puis exécute $onSuccess(User) dans la même transaction.
     */
    public function verify(string $token, string $otp, Purpose $purpose, ?AuthSession $session, Closure $onSuccess): mixed
    {
        return Tx::run(function () use ($token, $otp, $purpose, $session, $onSuccess) {
            [$challenge, $user] = $this->lock($token);
            if (! $challenge?->isUsable() || $challenge->purpose !== $purpose || $challenge->session_id !== $session?->id) {
                return $this->invalidChallenge();
            }
            $this->assertNotLocked($user);

            if (! hash_equals($challenge->otp_hash, Secrets::hashOtp($challenge->id, $otp))) {
                // Compteur porté par le compte : un renvoi ou un nouveau challenge ne le remet pas à zéro.
                $user->otp_failed_attempts++;
                $locked = $user->otp_failed_attempts >= config('lesnormes.otp.max_attempts');
                if ($locked) {
                    $user->otp_failed_attempts = 0;
                    $user->otp_locked_until = now()->addSeconds(config('lesnormes.otp.lock'));
                }
                $user->save();

                return $locked
                    ? ApiException::tooMany(config('lesnormes.otp.lock'), 'OTP_LOCKED')
                    : new ApiException(401, 'INVALID_OTP', 'Code incorrect ou expiré.');
            }

            $challenge->update(['consumed_at' => now()]);
            $user->update(['otp_failed_attempts' => 0, 'otp_locked_until' => null]);

            return $onSuccess($user);
        });
    }

    /** Verrouille toujours le compte avant le challenge, pour éviter les interblocages. */
    private function lock(string $token): array
    {
        $found = OtpChallenge::where('token_hash', Secrets::hash($token))->first(['id', 'user_id']);
        if ($found === null) {
            return [null, null];
        }
        $user = User::lockForUpdate()->findOrFail($found->user_id);
        Audit::subject($user);

        return [OtpChallenge::lockForUpdate()->findOrFail($found->id), $user];
    }

    private function sendCode(OtpChallenge $challenge, User $user): void
    {
        $otp = Secrets::otp();
        $challenge->fill([
            'otp_hash' => Secrets::hashOtp($challenge->id, $otp),
            'last_sent_at' => now(),
            'expires_at' => now()->addSeconds(config('lesnormes.otp.ttl'))->min($challenge->hard_expires_at),
        ])->save();
        SendSecurityMail::dispatch($user->id, 'otp', $otp);
    }

    private function countSend(User $user): void
    {
        Throttle::hit('otp-send:'.$user->id, config('lesnormes.otp.max_sends'));
    }

    private function assertNotLocked(User $user): void
    {
        if ($user->otp_locked_until?->isFuture()) {
            throw ApiException::tooMany((int) now()->diffInSeconds($user->otp_locked_until), 'OTP_LOCKED');
        }
    }

    private function invalidChallenge(): ApiException
    {
        return new ApiException(401, 'INVALID_CHALLENGE', 'Demande de vérification invalide ou expirée.');
    }
}
