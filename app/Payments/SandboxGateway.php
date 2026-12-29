<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Prestataire fictif, interdit en production. L'état se règle avec « php artisan payment:simulate ». */
class SandboxGateway implements PaymentGateway
{
    public function start(Payment $payment): array
    {
        return [
            'provider_reference' => 'SANDBOX-'.$payment->id,
            'checkout_url' => config('lesnormes.frontend_url').'/sandbox-payment/'.$payment->id,
        ];
    }

    public function paymentIdFrom(Request $request): ?string
    {
        $id = $request->input('payment_id');

        return is_string($id) ? $id : null;
    }

    public function status(Payment $payment): ProviderStatus
    {
        return new ProviderStatus(...Cache::get(self::key($payment), ['state' => Payment::PENDING]));
    }

    public static function simulate(Payment $payment, string $state, ?string $amount = null): void
    {
        Cache::put(self::key($payment), [
            'state' => $state, 'amount' => $amount ?? (string) $payment->amount, 'currency' => $payment->currency,
        ], 86400);
    }

    private static function key(Payment $payment): string
    {
        return 'sandbox-payment:'.$payment->id;
    }
}
