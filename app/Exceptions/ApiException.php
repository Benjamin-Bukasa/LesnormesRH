<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Erreur métier renvoyée au client : statut HTTP, code stable et message. */
class ApiException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $errors = [],
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function unauthenticated(): self
    {
        return new self(401, 'UNAUTHENTICATED', 'Authentification requise ou expirée.');
    }

    public static function forbidden(string $code = 'FORBIDDEN', string $message = "Vous n'avez pas accès à cette action."): self
    {
        return new self(403, $code, $message);
    }

    public static function notFound(): self
    {
        return new self(404, 'NOT_FOUND', 'Ressource introuvable.');
    }

    public static function invalid(string $field, string $message): self
    {
        return new self(422, 'VALIDATION_ERROR', 'Vérifiez les informations saisies.', [$field => [$message]]);
    }

    public static function tooMany(int $retryAfter, string $code = 'TOO_MANY_ATTEMPTS'): self
    {
        return new self(429, $code, 'Trop de tentatives. Réessayez plus tard.', retryAfter: max(1, $retryAfter));
    }

    public function report(): bool
    {
        return true; // erreur attendue : auditée, mais pas écrite dans les journaux techniques
    }

    public function render(): JsonResponse
    {
        return self::response($this->status, $this->errorCode, $this->getMessage(), $this->errors,
            $this->retryAfter ? ['Retry-After' => $this->retryAfter] : []);
    }

    public static function response(int $status, string $code, string $message, array $errors = [], array $headers = []): JsonResponse
    {
        $response = response()->json(
            ['code' => $code, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $status, $headers);
        $response->headers->set('X-Error-Code', $code);

        return $response;
    }
}
