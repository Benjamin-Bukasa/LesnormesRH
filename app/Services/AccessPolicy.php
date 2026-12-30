<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\AuthSession;
use App\Models\Tenant;
use App\Models\User;

/** Conditions d'accès communes : entreprise active, abonnement valide, compte actif, 2FA. */
class AccessPolicy
{
    public static function tenantIsUsable(Tenant $tenant): bool
    {
        return $tenant->status === Tenant::ACTIVE
            && ($tenant->is_platform || $tenant->currentSubscription() !== null);
    }

    public static function assertTenant(Tenant $tenant): void
    {
        if ($tenant->status !== Tenant::ACTIVE) {
            throw ApiException::forbidden('TENANT_INACTIVE', "L'entreprise n'est pas active.");
        }
        if (! self::tenantIsUsable($tenant)) {
            throw ApiException::forbidden('SUBSCRIPTION_INACTIVE', "L'abonnement de l'entreprise n'est pas valide.");
        }
    }

    public static function assertUser(User $user): void
    {
        if (! $user->isActive()) {
            throw ApiException::forbidden('ACCOUNT_INACTIVE', "Ce compte n'est pas actif.");
        }
        self::assertTenant($user->tenant);
    }

    public static function assertSessionTwoFactor(User $user, AuthSession $session): void
    {
        if ($user->needsTwoFactor() && $session->two_factor_verified_at === null) {
            throw new ApiException(401, 'TWO_FACTOR_REQUIRED', 'Reconnectez-vous avec la vérification en deux étapes.');
        }
    }
}
