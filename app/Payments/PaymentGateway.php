<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/** Contrat à implémenter pour chaque prestataire (FlexPay, pawaPay, etc.). */
interface PaymentGateway
{
    /**
     * Crée le paiement chez le prestataire. Utiliser $payment->id comme référence marchande.
     *
     * @return array{provider_reference: string, checkout_url: string}
     */
    public function start(Payment $payment): array;

    /** Retrouve notre identifiant de paiement dans une notification. Son contenu n'est jamais cru sur parole. */
    public function paymentIdFrom(Request $request): ?string;

    /** Interroge l'API du prestataire avec nos identifiants : seule source de vérité (QA-08). */
    public function status(Payment $payment): ProviderStatus;
}
