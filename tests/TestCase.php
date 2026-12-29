<?php

namespace Tests;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'Un mot de passe solide 1';

    protected const NEW_PASSWORD = 'Un autre mot de passe 2';

    protected function api(string $method, string $uri, array $body = [], ?string $token = null): TestResponse
    {
        return $this->json($method, "/api/v1/$uri", $body, $token ? ['Authorization' => "Bearer $token"] : []);
    }

    protected function plan(int $max = 10): SubscriptionPlan
    {
        return SubscriptionPlan::create(['code' => uniqid('P'), 'name' => 'Test', 'max_users' => $max,
            'price_monthly' => 10, 'price_annual' => 100, 'currency' => 'USD']);
    }

    protected function signup(string $slug, int $max = 10, string $cycle = 'MONTHLY', string $method = 'MANUAL'): TestResponse
    {
        return $this->api('POST', 'tenants/register', [
            'name' => "Société $slug", 'slug' => $slug, 'email' => "contact@$slug.com", 'contact_first_name' => 'Ada',
            'contact_last_name' => 'Admin', 'contact_email' => "admin@$slug.com",
            'plan_id' => $this->plan($max)->id, 'billing_cycle' => $cycle, 'payment_method' => $method,
        ]);
    }

    /** Entreprise active avec un administrateur actif. */
    protected function tenant(string $slug = 'acme', int $max = 10): Tenant
    {
        $this->signup($slug, $max)->assertCreated();
        $tenant = app(TenantService::class)->approve($slug, "PAY-$slug");
        $this->activate($tenant->users()->first());

        return $tenant;
    }

    protected function activate(User $user): User
    {
        $user->update(['password' => self::PASSWORD, 'status' => UserStatus::Active,
            'email_verified_at' => now(), 'activated_at' => now()]);

        return $user;
    }

    protected function admin(Tenant $tenant): User
    {
        return $tenant->users()->oldest()->first();
    }

    protected function role(Tenant $tenant, string $code = Role::EMPLOYEE): Role
    {
        return $tenant->roles()->where('code', $code)->first();
    }

    protected function member(Tenant $tenant, string $email = 'emp@acme.com', string $role = Role::EMPLOYEE): User
    {
        return $this->activate($tenant->users()->create(['first_name' => 'Eli', 'last_name' => 'Employé', 'email' => $email,
            'role_id' => $this->role($tenant, $role)->id]));
    }

    protected function login(User $user, string $password = self::PASSWORD): TestResponse
    {
        return $this->api('POST', 'auth/login',
            ['tenant_slug' => $user->tenant->slug, 'email' => $user->email, 'password' => $password]);
    }

    protected function accessToken(User $user): string
    {
        return $this->login($user)->assertOk()->json('data.access_token');
    }

    /** Contenu des emails réellement envoyés, dans l'ordre. */
    protected function mails(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($m) => $m->getOriginalMessage()->getTextBody())->all();
    }

    protected function mailedToken(): string
    {
        preg_match_all('/#token=(\S+)/', implode("\n", $this->mails()), $m);

        return end($m[1]);
    }

    protected function mailedOtp(): string
    {
        preg_match_all('/Votre code : (\d{6})/', implode("\n", $this->mails()), $m);

        return end($m[1]);
    }

    protected function wrongOtp(): string
    {
        return $this->mailedOtp() === '000000' ? '000001' : '000000';
    }
}
