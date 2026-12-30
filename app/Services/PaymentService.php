<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Payments\PaymentGateway;
use App\Payments\ProviderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/** Paiement en ligne de l'inscription ; mène à la même activation que la validation manuelle. */
class PaymentService
{
    public function __construct(private TenantService $tenants) {}

    public static function provider(): ?string
    {
        return config('lesnormes.payment.provider') ?: null;
    }

    public static function assertAvailable(): void
    {
        if (self::provider() === null) {
            throw new ApiException(409, 'ONLINE_PAYMENT_UNAVAILABLE', "Le paiement en ligne n'est pas disponible. Choisissez la validation manuelle.");
        }
    }

    /** Renvoie le paiement en cours, ou en démarre un nouveau si le précédent a échoué. */
    public function checkout(Tenant $tenant): Payment
    {
        self::assertAvailable();
        $payment = Tx::run(function () use ($tenant) {
            $tenant = Tenant::lockForUpdate()->findOrFail($tenant->id);
            $subscription = $tenant->subscriptions()->where('status', Subscription::PENDING)->first();
            if ($tenant->status !== Tenant::INACTIVE || $subscription === null) {
                throw new ApiException(409, 'TENANT_NOT_PENDING', "Cette inscription n'attend pas de paiement.");
            }

            return Payment::where('subscription_id', $subscription->id)->where('status', Payment::PENDING)
                ->where('provider', self::provider())->first()
                ?? Payment::create([
                    'tenant_id' => $tenant->id, 'subscription_id' => $subscription->id, 'provider' => self::provider(),
                    'amount' => $subscription->amount, 'currency' => $subscription->currency, 'status' => Payment::PENDING,
                ]);
        });
        if ($payment->checkout_url === null) {
            try {
                // Un double clic ne doit pas créer deux paiements chez le prestataire.
                Cache::lock('checkout:'.$payment->id, 60)->block(15, function () use ($payment) {
                    if ($payment->refresh()->checkout_url === null) {
                        $payment->update($this->gateway($payment->provider)->start($payment));
                    }
                });
            } catch (Throwable $e) {
                report($e);
                throw new ApiException(503, 'PAYMENT_PROVIDER_ERROR', 'Le service de paiement ne répond pas. Réessayez plus tard.');
            }
        }

        return $payment;
    }

    /** Une notification déclenche seulement une vérification ; un inconnu ne peut donc rien valider. */
    public function notified(string $provider, Request $request): void
    {
        if ($provider !== self::provider()) {
            throw ApiException::notFound();
        }
        $id = $this->gateway($provider)->paymentIdFrom($request);
        $payment = $id !== null && Str::isUuid($id) ? Payment::where('provider', $provider)->find($id) : null;
        $this->check($payment ?? throw ApiException::notFound());
    }

    public function check(Payment $payment): Payment
    {
        if (in_array($payment->status, [Payment::PAID, Payment::REVIEW], true)) {
            return $payment;
        }
        $status = $this->gateway($payment->provider)->status($payment);

        return $status->state === Payment::PENDING ? $payment : $this->settle($payment, $status);
    }

    private function settle(Payment $payment, ProviderStatus $status): Payment
    {
        return Tx::run(function () use ($payment, $status) {
            // Même ordre de verrous que la validation manuelle : entreprise, puis paiement.
            $tenant = Tenant::lockForUpdate()->findOrFail($payment->tenant_id);
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            if (in_array($payment->status, [Payment::PAID, Payment::REVIEW], true)) {
                return $payment; // notification répétée
            }
            if ($status->state === Payment::FAILED) {
                $payment->update(['status' => Payment::FAILED]);
                Audit::log('PAYMENT_FAILED', status: Audit::FAILURE, context: ['payment_id' => $payment->id], tenantId: $tenant->id);

                return $payment;
            }

            $matches = bccomp($status->amount, (string) $payment->amount, 2) === 0 && $status->currency === $payment->currency;
            $pending = $tenant->status === Tenant::INACTIVE
                && Subscription::whereKey($payment->subscription_id)->where('status', Subscription::PENDING)->exists();
            if (! $matches || ! $pending) {
                $payment->update(['status' => Payment::REVIEW, 'paid_at' => now()]);
                Audit::log('PAYMENT_REVIEW_REQUIRED', status: Audit::FAILURE, tenantId: $tenant->id, context: [
                    'payment_id' => $payment->id, 'reason' => $matches ? 'TENANT_NOT_PENDING' : 'AMOUNT_MISMATCH',
                ]);
                $this->tenants->alertPlatform('payment_review', $tenant);

                return $payment;
            }

            $payment->update(['status' => Payment::PAID, 'paid_at' => now()]);
            $this->tenants->approve($tenant->slug, $payment->provider.':'.$payment->id);

            return $payment;
        });
    }

    private function gateway(string $provider): PaymentGateway
    {
        return app(config("lesnormes.payment.gateways.$provider")
            ?? throw new \RuntimeException("Prestataire de paiement inconnu : $provider"));
    }
}
