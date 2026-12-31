<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;

/** Une seule des permissions citées suffit. */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): mixed
    {
        foreach ($permissions as $permission) {
            if ($request->user()->hasPermission(Permission::from($permission))) {
                return $next($request);
            }
        }

        throw ApiException::forbidden();
    }
}
