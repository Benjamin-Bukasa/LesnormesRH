<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Services\Audit;
use Closure;
use Illuminate\Http\Request;

/** HTTPS obligatoire, réponses JSON non mises en cache, et audit centralisé des refus. */
class ApiDefaults
{
    public function handle(Request $request, Closure $next): mixed
    {
        $request->headers->set('Accept', 'application/json');
        $response = config('lesnormes.force_https') && ! $request->secure()
            ? ApiException::response(403, 'HTTPS_REQUIRED', 'HTTPS est obligatoire.')
            : $next($request);

        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        $this->auditRefusal($request, $response->getStatusCode(), $response->headers->get('X-Error-Code'));
        $response->headers->remove('X-Error-Code');

        return $response;
    }

    /** Exécuté après l'annulation éventuelle de la transaction : le refus est toujours conservé. */
    private function auditRefusal(Request $request, int $status, ?string $code): void
    {
        $actor = $request->attributes->get('auth_session')?->user;
        $subject = $request->attributes->get('audit_subject') ?? $actor;
        $crossTenant = $request->attributes->get('audit_cross_tenant');

        if ($crossTenant) {
            Audit::log('CROSS_TENANT_ATTEMPT', $actor, $actor, Audit::FAILURE, $crossTenant);
        } elseif (in_array($status, [401, 403, 409, 429], true) && $code !== 'RATE_LIMITED') {
            $route = $request->route()?->getName() ?? 'unknown';
            Audit::log(strtoupper(str_replace(['.', '-'], '_', $route)), $subject, $actor, Audit::FAILURE, ['code' => $code]);
        }
    }
}
