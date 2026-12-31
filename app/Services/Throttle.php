<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Limites par compte et par IP (QA-06). L'essai est compté AVANT le contrôle, donc sans faille de concurrence. */
class Throttle
{
    public static function hit(string $key, int $max, ?int $window = null): void
    {
        $window ??= config('lesnormes.limits.window');
        if (self::increment($key, $window) > $max) {
            throw ApiException::tooMany(RateLimiter::availableIn($key));
        }
    }

    /**
     * N'utilise pas RateLimiter::hit() : il peut remettre le compteur à 1 quand
     * plusieurs requêtes simultanées créent la clé, ce qui offre des essais en plus.
     */
    private static function increment(string $key, int $window): int
    {
        do {
            Cache::add("$key:timer", now()->addSeconds($window)->timestamp, $window);
            Cache::add($key, 0, $window);
            $hits = Cache::increment($key);
        } while ($hits === false); // la clé a expiré entre les deux opérations

        return (int) $hits;
    }

    /** Un abonné IPv6 dispose de tout un bloc /64 : il compte pour une seule adresse. */
    public static function ip(): string
    {
        $ip = (string) request()->ip();
        $binary = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_pton($ip) : false;
        if ($binary === false || str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
            return $ip; // IPv4, y compris notée en IPv6
        }

        return inet_ntop(substr($binary, 0, 8).str_repeat("\0", 8)).'/64';
    }

    public static function accountKey(string $email): string
    {
        return 'pwd:'.hash('sha256', $email);
    }

    public static function password(string $accountKey): void
    {
        self::hit('pwd-ip:'.self::ip(), config('lesnormes.limits.password_per_ip'));
        self::hit($accountKey, config('lesnormes.limits.password_per_account'));
    }

    public static function passwordAccepted(string $accountKey): void
    {
        RateLimiter::clear($accountKey);
        Cache::decrement('pwd-ip:'.self::ip());
    }

    /** Réauthentification d'un utilisateur connecté ; même compteur que la connexion. */
    public static function reauthenticate(User $user, string $password): void
    {
        $key = self::accountKey($user->email);
        self::password($key);
        if (! Passwords::check($password, $user->password)) {
            throw new ApiException(401, 'INVALID_PASSWORD', 'Mot de passe incorrect.');
        }
        self::passwordAccepted($key);
    }
}
