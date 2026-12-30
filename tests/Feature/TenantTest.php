<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\TenantService;
use Tests\TestCase;

class TenantTest extends TestCase
{
    public function test_public_signup_stays_inactive_until_approval(): void
    {
        $this->signup('acme', cycle: 'ANNUAL')->assertCreated()->assertJsonPath('data.status', 'INACTIVE')
            ->assertJsonPath('data.subscription_status', 'PENDING');
        $this->assertCount(1, $this->mails()); // accusé de réception, sans invitation
        $this->assertStringNotContainsString('/activate', implode($this->mails()));
        $this->assertDatabaseHas('subscriptions', ['status' => 'PENDING', 'amount' => 100, 'starts_at' => null]);

        $this->artisan('tenant:approve', ['slug' => 'acme', 'payment_reference' => 'PAY-1'])->assertSuccessful();
        $tenant = Tenant::first();
        $this->assertSame(Tenant::ACTIVE, $tenant->status);
        $this->assertTrue($tenant->currentSubscription()->ends_at->isAfter(now()->addMonths(11)));

        $this->api('POST', 'auth/activate', ['invitation_token' => $this->mailedToken(), 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD])->assertOk();
        $this->login($this->admin($tenant))->assertOk();
    }

    public function test_approval_is_not_repeatable_and_a_payment_serves_once(): void
    {
        $this->signup('acme');
        $this->signup('beta');
        $approve = fn ($slug, $ref) => $this->artisan('tenant:approve', ['slug' => $slug, 'payment_reference' => $ref]);
        $approve('acme', 'PAY-1')->assertSuccessful();
        $approve('acme', 'PAY-2')->assertFailed();
        $approve('beta', 'PAY-1')->assertFailed();
        $approve('inconnue', 'PAY-3')->assertFailed();
        $this->assertSame(1, Subscription::where('status', 'ACTIVE')->count());
    }

    public function test_signup_validates_slug_and_plan(): void
    {
        $this->signup('acme')->assertCreated();
        $this->signup('acme')->assertConflict()->assertJsonPath('code', 'SLUG_ALREADY_USED');
        $this->signup('platform')->assertUnprocessable();
        $this->signup('pas_valide')->assertUnprocessable();
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_super_admin_logs_in_on_the_platform_slug_with_2fa(): void
    {
        $this->artisan('platform:install')->assertSuccessful();
        $this->api('POST', 'auth/activate', ['invitation_token' => $this->mailedToken(), 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD])->assertOk();
        $challenge = $this->api('POST', 'auth/login', ['tenant_slug' => 'platform', 'email' => 'root@example.com', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.two_factor_required', true)->json('data.challenge_token');
        $token = $this->api('POST', 'auth/2fa/verify', ['challenge_token' => $challenge, 'otp' => $this->mailedOtp()])->assertOk()->json('data.access_token');
        $this->api('GET', 'auth/me', token: $token)->assertJsonPath('data.role.code', 'SUPER_ADMIN');
        $this->api('GET', 'users', token: $token)->assertForbidden();

        $this->assertStringContainsString('existe déjà', app(TenantService::class)->installPlatform());
        $this->assertDatabaseCount('users', 1);
    }
}
