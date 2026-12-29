<?php

namespace App\Services;

use RuntimeException;

/** Génération et empreintes des jetons et des OTP. */
class Secrets
{
    public static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** Les jetons ont 256 bits d'entropie : une empreinte SHA-256 suffit. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function otp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** Un OTP a peu d'entropie : HMAC avec une clé serveur, lié à son challenge (QA-04). */
    public static function hashOtp(string $challengeId, string $otp): string
    {
        return hash_hmac('sha256', $challengeId.'|'.$otp, self::key('otp'));
    }

    public static function key(string $use): string
    {
        $configured = (string) config("lesnormes.$use.secret");
        if ($configured !== '') {
            if (strlen($configured) < 32) {
                throw new RuntimeException("La clé $use doit contenir au moins 32 caractères.");
            }

            return $configured;
        }
        $appKey = (string) config('app.key');
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY est absente : lancez php artisan key:generate.');
        }

        return bin2hex(hash_hkdf('sha256', $appKey, 32, 'lesnormesrh:'.$use));
    }
}
