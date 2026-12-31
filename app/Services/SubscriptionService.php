<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Abonnements d'une entreprise. Chaque période payée est une ligne : un renouvellement ajoute une période
 * qui commence à la fin de la précédente, donc aucun jour payé n'est perdu.
 * Toute écriture verrouille d'abord l'entreprise ; il n'existe jamais plus d'une période en attente.
 */
class SubscriptionService
{
    public function __construct(private AccountService $accounts) {}

    public function create(User $actor, array $data): Subscription
    {
        $platform = $this->isPlatform($actor);
        $plan = SubscriptionPlan::when(! $platform, fn ($q) => $q->where('is_public', true))->find($data['plan_id'])
            ?? throw ApiException::invalid('plan_id', "Ce plan n'existe pas.");

        return $this->write(function () use ($actor, $data, $platform, $plan) {
            $tenant = Tenant::where('is_platform', false)->lockForUpdate()->find($platform ? $data['tenant_id'] : $actor->tenant_id)
                ?? throw ApiException::invalid('tenant_id', "Cette entreprise n'existe pas.");
            $running = $tenant->subscriptions()->where('status', Subscription::ACTIVE)->where('ends_at', '>', now())->exists();
            if ($running) {
                throw $this->conflict('SUBSCRIPTION_ALREADY_ACTIVE', "Un abonnement est en cours. Renouvelez-le, ou annulez-le avant d'en choisir un autre.");
            }

            return $this->request($tenant, $plan, $data['billing_cycle'], $data['payment_reference'] ?? null, $actor, 'SUBSCRIPTION_CREATED');
        });
    }

    public function renew(User $actor, string $id, array $data): Subscription
    {
        $tenantId = $this->find($actor, $id)->tenant_id;

        return $this->write(function () use ($actor, $id, $data, $tenantId) {
            $tenant = Tenant::lockForUpdate()->findOrFail($tenantId);
            $subscription = Subscription::with('plan')->findOrFail($id);
            if ($subscription->starts_at === null) {
                throw $this->conflict('SUBSCRIPTION_NOT_RENEWABLE', "Cet abonnement n'a jamais été activé.");
            }

            return $this->request($tenant, $subscription->plan, $data['billing_cycle'] ?? $subscription->billing_cycle,
                $data['payment_reference'] ?? null, $actor, 'SUBSCRIPTION_RENEWAL_REQUESTED');
        });
    }

    /** Arrête le renouvellement ; les droits restent ouverts jusqu'à la fin de la période payée. */
    public function cancel(User $actor, string $id, ?string $reason): Subscription
    {
        $tenantId = $this->find($actor, $id)->tenant_id;

        return $this->write(function () use ($actor, $id, $reason, $tenantId) {
            $tenant = Tenant::lockForUpdate()->findOrFail($tenantId);
            $subscription = Subscription::findOrFail($id);
            if ($subscription->status === Subscription::CANCELLED) {
                return $subscription; // demande répétée : même résultat, sans nouvel effet
            }
            if ($subscription->ends_at?->isPast()) {
                throw $this->conflict('SUBSCRIPTION_ENDED', 'Cet abonnement est déjà terminé.');
            }

            $targets = $subscription->status === Subscription::PENDING
                ? $tenant->subscriptions()->whereKey($id)
                : $tenant->subscriptions()->where(fn ($q) => $q->where('status', Subscription::PENDING)
                    ->orWhere(fn ($q) => $q->where('status', Subscription::ACTIVE)->where('ends_at', '>', now())));
            $targets->update(['status' => Subscription::CANCELLED, 'cancelled_at' => now(), 'auto_renew' => false]);
            Audit::log('SUBSCRIPTION_CANCELLED', null, $actor, tenantId: $tenant->id,
                context: ['subscription_id' => $id, 'reason' => $reason]);

            return $subscription->refresh();
        });
    }

    /**
     * Active la période en attente, après vérification du paiement. À appeler dans une transaction, entreprise verrouillée.
     * Une entreprise INACTIVE est ouverte et son administrateur invité ; une entreprise suspendue le reste.
     */
    public function confirm(Tenant $tenant, string $paymentReference, ?User $actor): Subscription
    {
        $subscription = $this->pending($tenant)
            ?? throw $this->conflict('SUBSCRIPTION_NOT_PENDING', 'Aucun abonnement en attente.');
        if (Subscription::where('payment_reference', $paymentReference)->exists()) {
            throw $this->paymentUsed();
        }

        $start = $this->accessEndsAt($tenant) ?? now();
        $subscription->update([
            'status' => Subscription::ACTIVE,
            'payment_reference' => $paymentReference,
            'starts_at' => $start,
            'ends_at' => $subscription->billing_cycle === 'ANNUAL'
                ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow(),
        ]);
        $context = ['subscription_id' => $subscription->id, 'payment_reference' => $paymentReference];
        if ($tenant->status === Tenant::INACTIVE) {
            $tenant->update(['status' => Tenant::ACTIVE]);
            $admin = $tenant->users()->where('status', UserStatus::Pending)
                ->whereHas('role', fn ($q) => $q->where('code', Role::TENANT_ADMIN))->firstOrFail();
            $this->accounts->invite($admin);
            Audit::log('TENANT_APPROVED', $admin, $actor, context: $context);
        } else {
            Audit::log('SUBSCRIPTION_ACTIVATED', null, $actor, context: $context, tenantId: $tenant->id);
        }

        return $subscription;
    }

    /** Abonnement que l'appelant a le droit de voir ; celui d'une autre entreprise est « introuvable ». */
    public function find(User $actor, string $id): Subscription
    {
        $subscription = Subscription::find($id);
        if ($subscription && ! $this->isPlatform($actor) && $subscription->tenant_id !== $actor->tenant_id) {
            Audit::crossTenant('subscription', $id);
            $subscription = null;
        }

        return $subscription ?? throw ApiException::notFound();
    }

    public function pending(Tenant $tenant): ?Subscription
    {
        return $tenant->subscriptions()->where('status', Subscription::PENDING)->first();
    }

    /** Fin réelle des droits, périodes suivantes déjà payées comprises. */
    public function accessEndsAt(Tenant $tenant): ?Carbon
    {
        $end = $tenant->subscriptions()->whereIn('status', [Subscription::ACTIVE, Subscription::CANCELLED])
            ->where('ends_at', '>', now())->max('ends_at');

        return $end === null ? null : Carbon::parse($end);
    }

    /** @return array{max_users: int, used_users: int, remaining_users: int, over_quota: bool} */
    public function usage(Tenant $tenant): array
    {
        return Tx::run(function () use ($tenant) {
            // Même verrou que la création de compte : plafond et comptes sont lus au même instant.
            $tenant = Tenant::sharedLock()->findOrFail($tenant->id);
            $max = $tenant->currentSubscription()?->max_users ?? throw ApiException::notFound();
            $used = AccountService::usedSeats($tenant);

            return ['max_users' => $max, 'used_users' => $used, 'remaining_users' => max(0, $max - $used), 'over_quota' => $used > $max];
        });
    }

    private function request(Tenant $tenant, SubscriptionPlan $plan, string $cycle, ?string $reference, User $actor, string $event): Subscription
    {
        if ($this->pending($tenant)) {
            throw $this->conflict('SUBSCRIPTION_ALREADY_PENDING', 'Une demande attend déjà la vérification du paiement.');
        }
        $platform = $this->isPlatform($actor);
        $subscription = $tenant->subscriptions()->create([
            'plan_id' => $plan->id, 'billing_cycle' => $cycle, 'status' => Subscription::PENDING,
            'amount' => $cycle === 'ANNUAL' ? $plan->price_annual : $plan->price_monthly,
            'currency' => $plan->currency, 'max_users' => $plan->max_users,
            'declared_payment_reference' => $platform ? null : $reference,
        ]);
        Audit::log($event, null, $actor, tenantId: $tenant->id, context: ['subscription_id' => $subscription->id]);

        // Seule la plateforme peut certifier un paiement ; l'entreprise ne fait que l'annoncer.
        if ($platform && $reference !== null) {
            return $this->confirm($tenant, $reference, $actor);
        }
        if (! $platform) {
            TenantService::alertPlatform('subscription_pending', $tenant);
        }

        return $subscription;
    }

    private function write(Closure $work): Subscription
    {
        try {
            return Tx::run($work)->refresh();
        } catch (UniqueConstraintViolationException) {
            throw $this->paymentUsed(); // même référence confirmée au même instant pour une autre entreprise
        }
    }

    private function isPlatform(User $actor): bool
    {
        return $actor->hasPermission(Permission::PlatformTenantsManage);
    }

    private function paymentUsed(): ApiException
    {
        return $this->conflict('PAYMENT_ALREADY_USED', 'Cette référence de paiement a déjà été traitée.');
    }

    private function conflict(string $code, string $message): ApiException
    {
        return new ApiException(409, $code, $message);
    }
}
