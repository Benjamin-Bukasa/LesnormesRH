<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Services\SessionService;
use Closure;
use Illuminate\Http\Request;

class Authenticate
{
    public function __construct(private SessionService $sessions) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $jwt = $request->bearerToken() ?: throw ApiException::unauthenticated();
        $session = $this->sessions->authenticate($jwt);
        $request->attributes->set('auth_session', $session);
        $request->setUserResolver(fn () => $session->user);

        return $next($request);
    }
}
