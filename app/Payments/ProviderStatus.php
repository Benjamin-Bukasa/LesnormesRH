<?php

namespace App\Payments;

/** État d'un paiement tel que confirmé par le prestataire lui-même. */
final readonly class ProviderStatus
{
    /** @param 'PENDING'|'PAID'|'FAILED' $state */
    public function __construct(public string $state, public string $amount = '0', public string $currency = '') {}
}
