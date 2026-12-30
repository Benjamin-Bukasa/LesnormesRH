<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class Passwords
{
    /** Compare toujours à une empreinte, même sans compte, pour ne pas révéler son existence par le temps de réponse. */
    public static function check(string $password, ?string $hash): bool
    {
        $dummy = Cache::rememberForever('dummy-password-hash', fn () => Hash::make(Str::random(40)));
        $valid = Hash::check($password, $hash ?? $dummy);

        return $hash !== null && $valid;
    }
}
