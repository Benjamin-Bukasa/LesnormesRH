<?php

namespace App\Jobs;

use App\Services\AuthService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * La recherche du compte se fait hors de la requête : le temps de réponse est identique
 * que le compte existe ou non (API-12-01).
 */
class RequestPasswordReset implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(private string $slug, private string $email, private ?string $ip) {}

    public function handle(AuthService $auth): void
    {
        $auth->sendPasswordReset($this->slug, $this->email, $this->ip);
    }
}
