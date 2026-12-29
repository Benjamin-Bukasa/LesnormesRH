<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;

class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): mixed
    {
        if (! $request->user()->hasPermission(Permission::from($permission))) {
            throw ApiException::forbidden();
        }

        return $next($request);
    }
}
