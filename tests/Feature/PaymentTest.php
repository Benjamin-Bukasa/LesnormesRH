<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Payments\SandboxGateway;
use App\Services\TenantService;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    private function superAdminToken(): string
    {
        config(['lesnormes.super_admin.require_2fa' => false]);
        app(TenantService::class)->installPlatform();

        return $this->accessToken($this->activate(User::where('email', 'root@example.com')->first()));
    }

    /** @return array{Payment, string} */
    private function onlineSignup(string $slug = 'acme'): array
    {
        $token = $this->signup($slug, method: 'ONLINE')->assertCreated()->json('data.registration_token');
        $id = $this->pay($token)->assertOk()->json('data.id');

        return [Payment::find($id), $token];
    }

    private function pay(string $token)
    {
        return $this->api('POST', 'tenants/register/payment', ['registration_token' => $token]);
    }

    private function notify(Payment $payment)
    {
        return $this->api('POST', 'payments/webhook/sandbox', ['payment_id' => $payment->id, 'status' => 'PAID']);
    }

    private function invitations(): int
    {
        return substr_count(implode($this->mails()), '/activate#token=');
    }

    public function test_online_payment_activates_and_invites_automatically(): void
    {
        [$payment, $token] = $this->onlineSignup();
        SandboxGateway::simulate($payment, Payment::PAID);
        $this->notify($payment)->assertOk();
        $this->notify($payment)->assertOk(); // notification répétée

        $this->assertSame(Payment::PAID, $payment->refresh()->status);
        $this->assertSame(1, $this->invitations());
        $this->assertNotNull(Tenant::first()->currentSubscription());
        $this->api('POST', 'tenants/register/status', ['registration_token' => $token])
            ->assertJsonPath('data.tenant_status', 'ACTIVE')->assertJsonPath('data.payment_status', 'PAID');
        $this->pay($token)->assertConflict();
        $this->api('POST', 'auth/activate', ['invitation_token' => $this->mailedToken(), 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD])->assertOk();
        $this->login($this->admin(Tenant::first()))->assertOk();
    }

    public function test_forged_notification_activates_nothing(): void
    {
        [$payment] = $this->onlineSignup();
        $this->notify($payment)->assertOk(); // prétend « PAID », mais le prestataire dit « en attente »
        $this->assertSame(Tenant::INACTIVE, Tenant::first()->status);
        $this->assertSame(Payment::PENDING, $payment->refresh()->status);
        $this->api('POST', 'payments/webhook/sandbox', ['payment_id' => 'x'])->assertNotFound();
        $this->api('POST', 'payments/webhook/autre', ['payment_id' => $payment->id])->assertNotFound();
    }

    public function test_wrong_amount_is_held_for_review(): void
    {
        $this->superAdminToken();
        [$payment] = $this->onlineSignup();
        SandboxGateway::simulate($payment, Payment::PAID, '1.00');
        $this->notify($payment)->assertOk();
        $this->assertSame(Payment::REVIEW, $payment->refresh()->status);
        $this->assertSame(Tenant::INACTIVE, Tenant::where('slug', 'acme')->first()->status);
        $this->assertStringContainsString("n'a pas pu être appliqué", implode($this->mails()));
    }

    public function test_failed_payment_can_be_retried_and_pending_one_is_reused(): void
    {
        [$payment, $token] = $this->onlineSignup();
        $this->assertSame($payment->id, $this->pay($token)->json('data.id'));
        $this->artisan('payment:simulate', ['payment_id' => $payment->id, '--fail' => true])->assertSuccessful();
        $this->assertSame(Payment::FAILED, $payment->refresh()->status);
        $retry = $this->pay($token)->assertOk()->json('data.id');
        $this->assertNotSame($payment->id, $retry);
        $this->artisan('payment:simulate', ['payment_id' => $retry])->assertSuccessful();
        $this->assertSame(Tenant::ACTIVE, Tenant::first()->status);
        $this->pay('inconnu')->assertUnauthorized();
    }

    public function test_lost_notification_is_recovered_by_reconciliation(): void
    {
        [$payment] = $this->onlineSignup();
        SandboxGateway::simulate($payment, Payment::PAID);
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(Tenant::ACTIVE, Tenant::first()->status);
    }

    public function test_payment_received_after_manual_approval_is_held_for_review(): void
    {
        [$payment] = $this->onlineSignup();
        app(TenantService::class)->approve('acme', 'VIREMENT-1');
        SandboxGateway::simulate($payment, Payment::PAID);
        $this->notify($payment)->assertOk();
        $this->assertSame(Payment::REVIEW, $payment->refresh()->status);
        $this->assertSame(1, $this->invitations());
    }

    public function test_online_payment_can_be_disabled(): void
    {
        config(['lesnormes.payment.provider' => null]);
        $this->signup('acme', method: 'ONLINE')->assertConflict()->assertJsonPath('code', 'ONLINE_PAYMENT_UNAVAILABLE');
        $this->assertDatabaseCount('tenants', 0);
        $this->signup('acme')->assertCreated();
    }

    public function test_super_admin_lists_and_approves_from_the_api(): void
    {
        $token = $this->superAdminToken();
        $id = $this->signup('acme')->json('data.id');
        $this->signup('beta');
        $this->assertStringContainsString('Nouvelle entreprise : Société acme (acme)', implode($this->mails()));

        $this->api('GET', 'tenants?status=INACTIVE&search=acme', token: $token)->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'acme')->assertJsonPath('data.0.subscription.status', 'PENDING');
        $approve = fn (string $id, array $body) => $this->api('POST', "tenants/$id/approve", $body, $token);
        $approve($id, [])->assertUnprocessable();
        $approve('123', ['payment_reference' => 'PAY-1'])->assertUnprocessable();
        $approve(Tenant::where('slug', 'platform')->value('id'), ['payment_reference' => 'PAY-1'])->assertNotFound();
        $approve($id, ['payment_reference' => 'PAY-1'])->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $approve($id, ['payment_reference' => 'PAY-2'])->assertConflict();
        $approve(Tenant::where('slug', 'beta')->value('id'), ['payment_reference' => 'PAY-1'])->assertConflict();
        $this->assertDatabaseHas('security_events', ['event_type' => 'TENANT_APPROVED',
            'actor_id' => User::where('email', 'root@example.com')->value('id')]);
    }

    public function test_platform_routes_are_closed_to_tenant_admins(): void
    {
        $tenant = $this->tenant();
        $token = $this->accessToken($this->admin($tenant));
        foreach ([['GET', 'tenants'], ['POST', "tenants/{$tenant->id}/approve"], ['POST', "tenants/{$tenant->id}/invitation/resend"]] as [$method, $uri]) {
            $this->api($method, $uri)->assertUnauthorized();
            $this->api($method, $uri, token: $token)->assertForbidden();
        }
    }

    public function test_first_invitation_can_be_resent_until_activation(): void
    {
        $token = $this->superAdminToken();
        $id = $this->signup('acme')->json('data.id');
        $resend = fn () => $this->api('POST', "tenants/$id/invitation/resend", token: $token);
        $resend()->assertForbidden(); // pas encore validée
        app(TenantService::class)->approve('acme', 'PAY-1');
        $this->travel(5)->minutes();
        $resend()->assertStatus(202);
        $this->api('POST', 'auth/activate', ['invitation_token' => $this->mailedToken(), 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD])->assertOk();
        $resend()->assertConflict();
    }

    public function test_api34_only_public_plans_are_listed(): void
    {
        $this->plan();
        SubscriptionPlan::create(['code' => 'INTERNE', 'name' => 'Interne', 'max_users' => 1, 'price_monthly' => 0,
            'price_annual' => 0, 'currency' => 'USD', 'is_public' => false]);
        $this->api('GET', 'subscription-plans')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.prices.ANNUAL', fn ($p) => (float) $p === 100.0);
        $this->api('GET', 'subscription-plans?billing_cycle=MONTHLY')->assertJsonMissingPath('data.0.prices.ANNUAL');
        $this->api('GET', 'subscription-plans?billing_cycle=X')->assertUnprocessable();
    }
}
