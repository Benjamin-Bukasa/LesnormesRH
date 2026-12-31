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
    public function __construct(private AccountService $accounts) {}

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
                $tenant = Tenant::create([
                    'name' => $data['name'], 'slug' => $data['slug'], 'email' => $data['email'], 'status' => Tenant::INACTIVE,
                    'registration_token_hash' => Secrets::hash($token = Secrets::token()),
                ]);
                $admin = $tenant->roles()->create([
                    'code' => Role::TENANT_ADMIN, 'name' => 'Administrateur',
                    'permissions' => Permission::forTenantAdmin(), 'is_system' => true,
                ]);
                $tenant->roles()->create([
                    'code' => Role::EMPLOYEE, 'name' => 'Employé', 'permissions' => [], 'is_system' => true,
                ]);
                $tenant->subscriptions()->create([
                    'plan_id' => $plan->id,
                    'billing_cycle' => $data['billing_cycle'],
                    'status' => Subscription::PENDING,
                    'amount' => $data['billing_cycle'] === 'ANNUAL' ? $plan->price_annual : $plan->price_monthly,
                    'currency' => $plan->currency,
                    'max_users' => $plan->max_users,
                ]);
                $user = $tenant->users()->create([
                    'role_id' => $admin->id,
                    'first_name' => $data['contact_first_name'],
                    'last_name' => $data['contact_last_name'],
                    'email' => $data['contact_email'],
                    'status' => UserStatus::Pending,
                ]);
                Audit::log('TENANT_REGISTERED', $user);
                $online = $data['payment_method'] === 'ONLINE';
                SendSecurityMail::dispatch($user->id, $online ? 'signup_online' : 'signup_manual', $token);
                $this->alertPlatform($online ? 'tenant_signup_online' : 'tenant_signup_manual', $tenant);

                return ['tenant' => $tenant, 'registration_token' => $token];
            });
        } catch (UniqueConstraintViolationException) {
            if (Tenant::where('slug', $data['slug'])->exists()) {
                throw new ApiException(409, 'SLUG_ALREADY_USED', 'Cet identifiant est déjà utilisé.');
            }
            throw AccountService::emailTaken();
        }
    }

    /**
     * À appeler seulement après vérification du paiement par la plateforme (API-30-04/05) :
     * active l'abonnement et l'entreprise, puis invite le premier administrateur.
     */
    public function approve(string $slug, string $paymentReference, ?User $actor = null): Tenant
    {
        return Tx::run(function () use ($slug, $paymentReference, $actor) {
            $tenant = Tenant::where('slug', $slug)->where('is_platform', false)->lockForUpdate()->first()
                ?? throw ApiException::notFound();
            if ($tenant->status !== Tenant::INACTIVE) {
                throw $this->conflict('TENANT_NOT_PENDING', "Cette entreprise n'est pas en attente de validation.");
            }
            $subscription = $tenant->subscriptions()->where('status', Subscription::PENDING)->lockForUpdate()->first()
                ?? throw $this->conflict('SUBSCRIPTION_NOT_PENDING', 'Aucun abonnement en attente.');
            if (Subscription::where('payment_reference', $paymentReference)->exists()) {
                throw $this->conflict('PAYMENT_ALREADY_USED', 'Cette référence de paiement a déjà été traitée.');
            }

            $start = now();
            $subscription->update([
                'status' => Subscription::ACTIVE,
                'payment_reference' => $paymentReference,
                'starts_at' => $start,
                'ends_at' => $subscription->billing_cycle === 'ANNUAL'
                    ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow(),
            ]);
            $tenant->update(['status' => Tenant::ACTIVE]);
            $admin = $tenant->users()->where('status', UserStatus::Pending)
                ->whereHas('role', fn ($q) => $q->where('code', Role::TENANT_ADMIN))->firstOrFail();
            $this->accounts->invite($admin);
            Audit::log('TENANT_APPROVED', $admin, $actor, context: ['payment_reference' => $paymentReference]);

            return $tenant;
        });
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
    public function alertPlatform(string $template, Tenant $tenant): void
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
