<?php

namespace App\Services;

use App\Models\SecurityEvent;
use App\Models\User;

/** Journal de sécurité. Ne jamais y placer de mot de passe, jeton ou OTP. */
class Audit
{
    public const SUCCESS = 'SUCCESS';

    public const FAILURE = 'FAILURE';

    public static function log(
        string $event,
        ?User $target = null,
        ?User $actor = null,
        string $status = self::SUCCESS,
        array $context = [],
        ?string $tenantId = null,
        ?string $ip = null,
    ): void {
        $http = ! app()->runningInConsole() || app()->runningUnitTests();
        SecurityEvent::create([
            'tenant_id' => $tenantId ?? $target?->tenant_id ?? $actor?->tenant_id,
            'user_id' => $target?->id,
            'actor_id' => $actor?->id,
            'event_type' => $event,
            'status' => $status,
            'ip_address' => $ip ?? ($http ? request()->ip() : null),
            'user_agent' => $http ? self::userAgent() : null,
            'context' => $context ?: null,
        ]);
    }

    public static function userAgent(): ?string
    {
        $agent = request()->userAgent();

        return $agent === null ? null : mb_substr(mb_scrub($agent), 0, 255);
    }

    /** Compte visé, pour que le middleware AuditRefusals rattache un refus au bon utilisateur. */
    public static function subject(?User $user): void
    {
        request()->attributes->set('audit_subject', $user);
    }

    /** Signale une tentative d'accès à une ressource d'une autre entreprise. */
    public static function crossTenant(string $resource, string $id): void
    {
        request()->attributes->set('audit_cross_tenant', ['resource' => $resource, 'id' => $id]);
    }
}
