<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Support\Facades\DB;

class Tx
{
    /**
     * Transaction dont un refus peut être *renvoyé* (écritures conservées, ex. compteur d'échecs)
     * ou *levé* (tout est annulé).
     */
    public static function run(Closure $work): mixed
    {
        $result = DB::transaction($work, 3);
        if ($result instanceof ApiException) {
            throw $result;
        }

        return $result;
    }
}
