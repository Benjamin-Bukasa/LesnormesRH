<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\ApiDefaults;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [ApiDefaults::class, 'throttle:api']);
        $middleware->trimStrings(except: ['password', 'password_confirmation', 'current_password', 'new_password']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'new_password', 'otp',
            'invitation_token', 'reset_token', 'refresh_token', 'challenge_token']);
        $exceptions->shouldRenderJsonWhen(fn () => true);

        $exceptions->render(fn (ValidationException $e) => ApiException::response(
            422, 'VALIDATION_ERROR', 'Vérifiez les informations saisies.', $e->errors()));
        $exceptions->render(fn (ThrottleRequestsException $e) => ApiException::response(
            429, 'RATE_LIMITED', 'Trop de tentatives. Réessayez plus tard.', headers: $e->getHeaders()));
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $status = $e->getStatusCode();

            return $status >= 500 ? null : ApiException::response($status, $status === 404 ? 'NOT_FOUND' : 'HTTP_'.$status,
                $status === 404 ? 'Ressource introuvable.' : 'Requête refusée.', headers: $e->getHeaders());
        });
        $exceptions->render(fn (Throwable $e) => $e instanceof ApiException || config('app.debug') ? null
            : ApiException::response(500, 'INTERNAL_ERROR', 'Une erreur interne est survenue.'));
    })->create();
