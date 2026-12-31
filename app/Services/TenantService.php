<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Jobs\SendSecurityMail;
use App\Models\Role;
use App\Models\SecurityToken;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

class TenantService
{
    public function __construct(
        private AccountService $accounts,
        private SubscriptionService $subscriptions,
        private SessionService $sessions,
    ) {}

    /**
     * Inscription publique : tout reste en attente jusqu'au paiement en ligne ou à la validation manuelle.
     *
     * @return array{tenant: Tenant, registration_token: string}
     */
    public function register(array $data): array
    {
        $plan = SubscriptionPlan::where('is_public', true)->find($data['plan_id'])
            ?? throw ApiException::invalid('plan_id', "Ce plan n'existe pas.");
        try {
            return Tx::run(function () use ($data, $plan) {
                [$tenant, $user] = $this->provision($data, $token = Secrets::token());
                $tenant->subscriptions()->create([
                    'plan_id' => $plan->id,
                    'billing_cycle' => $data['billing_cycle'],
                    'status' => Subscription::PENDING,
                    'amount' => $data['billing_cycle'] === 'ANNUAL' ? $plan->price_annual : $plan->price_monthly,
                    'currency' => $plan->currency,
                    'max_users' => $plan->max_users,
                ]);
                Audit::log('TENANT_REGISTERED', $user);
                $online = $data['payment_method'] === 'ONLINE';
                SendSecurityMail::dispatch($user->id, $online ? 'signup_online' : 'signup_manual', $token);
                $this->alertPlatform($online ? 'tenant_signup_online' : 'tenant_signup_manual', $tenant);

                return ['tenant' => $tenant, 'registration_token' => $token];
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicate($data);
        }
    }

    /** Création par le SUPER_ADMIN (API-25) : INACTIVE jusqu'à l'activation d'un abonnement. */
    public function create(User $actor, array $data): Tenant
    {
        try {
            return Tx::run(function () use ($actor, $data) {
                [$tenant, $admin] = $this->provision($data);
                $this->accounts->invite($admin, 'invitation_pending');
                Audit::log('TENANT_CREATED', $admin, $actor);

                return $tenant;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicate($data);
        }
    }

    public function update(User $actor, string $id, array $data): Tenant
    {
        $this->accessible($actor, $id);

        return Tx::run(function () use ($actor, $id, $data) {
            $tenant = Tenant::lockForUpdate()->findOrFail($id);
            $tenant->update($data);
            Audit::log('TENANT_UPDATED', null, $actor, context: ['fields' => array_keys($data)], tenantId: $id);

            return $tenant;
        });
    }

    /** ACTIVE <-> SUSPENDED. Une entreprise INACTIVE s'ouvre seulement par l'activation de son abonnement. */
    public function changeStatus(User $actor, string $id, string $next, ?string $reason): Tenant
    {
        $this->find($id);

        return Tx::run(function () use ($actor, $id, $next, $reason) {
            $tenant = Tenant::lockForUpdate()->findOrFail($id);
            $previous = $tenant->status;
            if ($previous !== ($next === Tenant::ACTIVE ? Tenant::SUSPENDED : Tenant::ACTIVE)) {
                throw $this->conflict('INVALID_STATUS_TRANSITION', "Ce changement de statut n'est pas autorisé.");
            }
            if ($next === Tenant::ACTIVE && $tenant->currentSubscription() === null) {
                throw $this->conflict('SUBSCRIPTION_INACTIVE', "Renouvelez d'abord l'abonnement de cette entreprise.");
            }
            $tenant->update(['status' => $next]);
            if ($next === Tenant::SUSPENDED) {
                $this->sessions->revokeTenant($id, 'TENANT_SUSPENDED');
            }
            Audit::log('TENANT_STATUS_CHANGED', null, $actor, tenantId: $id,
                context: ['from' => $previous, 'to' => $next, 'reason' => $reason]);

            return $tenant;
        });
    }

    /** Toute entreprise pour le SUPER_ADMIN, la sienne pour les autres ; sinon « introuvable ». */
    public function accessible(User $actor, string $id): Tenant
    {
        if ($actor->hasPermission(Permission::PlatformTenantsManage)) {
            return $this->find($id);
        }
        if ($actor->tenant_id !== $id) {
            if (Tenant::whereKey($id)->exists()) {
                Audit::crossTenant('tenant', $id);
            }
            throw ApiException::notFound();
        }

        return $actor->tenant;
    }

    /** @return array{Tenant, User} entreprise INACTIVE, ses rôles et son premier administrateur */
    private function provision(array $data, ?string $registrationToken = null): array
    {
        $tenant = Tenant::create([
            'name' => $data['name'], 'slug' => $data['slug'], 'email' => $data['email'], 'status' => Tenant::INACTIVE,
            'registration_token_hash' => $registrationToken === null ? null : Secrets::hash($registrationToken),
        ]);
        $admin = $tenant->roles()->create([
            'code' => Role::TENANT_ADMIN, 'name' => 'Administrateur',
            'permissions' => Permission::forTenantAdmin(), 'is_system' => true,
        ]);
        $tenant->roles()->create([
            'code' => Role::EMPLOYEE, 'name' => 'Employé', 'permissions' => [], 'is_system' => true,
        ]);
        $user = $tenant->users()->create([
            'role_id' => $admin->id,
            'first_name' => $data['contact_first_name'],
            'last_name' => $data['contact_last_name'],
            'email' => $data['contact_email'],
            'status' => UserStatus::Pending,
        ]);

        return [$tenant, $user];
    }

    private function duplicate(array $data): ApiException
    {
        return Tenant::where('slug', $data['slug'])->exists()
            ? $this->conflict('SLUG_ALREADY_USED', 'Cet identifiant est déjà utilisé.')
            : AccountService::emailTaken();
    }

    /**
     * À appeler seulement après vérification du paiement par la plateforme (API-30-04/05) :
     * active l'abonnement ou le renouvellement en attente et, si besoin, ouvre l'entreprise.
     */
    public function approve(string $slug, string $paymentReference, ?User $actor = null): Tenant
    {
        try {
            return Tx::run(function () use ($slug, $paymentReference, $actor) {
                $tenant = Tenant::where('slug', $slug)->where('is_platform', false)->lockForUpdate()->first()
                    ?? throw ApiException::notFound();
                if ($tenant->status !== Tenant::INACTIVE && $this->subscriptions->pending($tenant) === null) {
                    throw $this->conflict('TENANT_NOT_PENDING', "Cette entreprise n'est pas en attente de validation.");
                }
                $this->subscriptions->confirm($tenant, $paymentReference, $actor);

                return $tenant;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->conflict('PAYMENT_ALREADY_USED', 'Cette référence de paiement a déjà été traitée.');
        }
    }

    public function find(string $id): Tenant
    {
        return Tenant::where('is_platform', false)->find($id) ?? throw ApiException::notFound();
    }

    public function byRegistrationToken(string $token): Tenant
    {
        return Tenant::where('registration_token_hash', Secrets::hash($token))->first()
            ?? throw new ApiException(401, 'INVALID_TOKEN', "Lien d'inscription invalide.");
    }

    /** Débloque une entreprise dont le tout premier administrateur n'a pas activé son compte à temps. */
    public function resendFirstInvitation(string $id, User $actor): SecurityToken
    {
        $this->find($id);
        Throttle::hit('invite-first:'.$id, config('lesnormes.limits.invitation_resend'));

        return Tx::run(function () use ($id, $actor) {
            $tenant = Tenant::lockForUpdate()->findOrFail($id);
            AccessPolicy::assertTenant($tenant);
            $admins = $tenant->users()->whereHas('role', fn ($q) => $q->where('code', Role::TENANT_ADMIN));
            if ((clone $admins)->whereNotNull('activated_at')->exists()) {
                throw $this->conflict('ADMIN_ALREADY_ACTIVATED', "L'administrateur de cette entreprise a déjà activé son compte.");
            }
            $admin = $admins->where('status', UserStatus::Pending)->oldest()->first() ?? throw ApiException::notFound();
            $token = $this->accounts->invite($admin);
            Audit::log('INVITATION_RESENT', $admin, $actor);

            return $token;
        });
    }

    /** Prévient les SUPER_ADMIN actifs. */
    public static function alertPlatform(string $template, Tenant $tenant): void
    {
        User::where('status', UserStatus::Active)
            ->whereHas('role', fn ($q) => $q->where('code', Role::SUPER_ADMIN))
            ->pluck('id')->each(fn ($id) => SendSecurityMail::dispatch($id, $template, "{$tenant->name} ({$tenant->slug})"));
    }

    private function conflict(string $code, string $message): ApiException
    {
        return new ApiException(409, $code, $message);
    }

    /** Crée l'espace plateforme et le premier SUPER_ADMIN ; sans effet s'il existe déjà. */
    public function installPlatform(): string
    {
        $config = config('lesnormes.super_admin');
        $email = mb_strtolower(trim((string) $config['email']));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Renseignez SUPER_ADMIN_EMAIL avec une adresse valide.');
        }

        return Tx::run(function () use ($config, $email) {
            $tenant = Tenant::firstOrCreate(['slug' => config('lesnormes.platform_slug')], [
                'name' => 'LesnormesRH', 'email' => $email, 'status' => Tenant::ACTIVE,
                'is_platform' => true, 'two_factor_required' => $config['require_2fa'],
            ]);
            $role = Role::firstOrCreate(['tenant_id' => $tenant->id, 'code' => Role::SUPER_ADMIN], [
                'name' => 'Super administrateur', 'is_system' => true,
                'permissions' => [Permission::PlatformTenantsManage->value],
            ]);
            $existing = $tenant->users()->where('role_id', $role->id)->oldest()->first();
            if ($existing && $existing->status !== UserStatus::Pending) {
                return 'Un SUPER_ADMIN existe déjà : aucune modification.';
            }
            $user = $existing ?? $tenant->users()->create([
                'role_id' => $role->id, 'first_name' => $config['first_name'], 'last_name' => $config['last_name'],
                'email' => $email, 'status' => UserStatus::Pending,
            ]);
            $this->accounts->invite($user);
            Audit::log($existing ? 'INVITATION_RESENT' : 'ACCOUNT_CREATED', $user);

            return "Invitation envoyée au SUPER_ADMIN : {$user->email}";
        });
    }
}
