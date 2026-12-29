<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ValidateUuid
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Str::isUuid($request->route('id'))) {
            throw ApiException::invalid('id', 'Identifiant invalide.');
        }

        return $next($request);
    }
}
