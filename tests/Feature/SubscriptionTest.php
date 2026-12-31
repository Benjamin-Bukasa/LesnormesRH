<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SecurityEvent;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Payments\SandboxGateway;
use App\Services\TenantService;
use Illuminate\Support\Str;
use Tests\TestCase;

/** API-25, API-27 à API-33 et API-35. */
class SubscriptionTest extends TestCase
{
    private ?string $super = null;

    private function super(): string
    {
        if ($this->super === null) {
            config(['lesnormes.super_admin.require_2fa' => false]);
            app(TenantService::class)->installPlatform();
            $this->super = $this->accessToken($this->activate(User::where('email', 'root@example.com')->first()));
        }

        return $this->super;
    }

    private function newTenant(array $with = []): array
    {
        return $with + ['name' => 'Gamma SARL', 'slug' => 'gamma', 'email' => 'contact@gamma.com', 'contact_first_name' => 'Gina',
            'contact_last_name' => 'Gamma', 'contact_email' => 'gina@gamma.com'];
    }

    private function current(Tenant $tenant): Subscription
    {
        return $tenant->subscriptions()->oldest()->first();
    }

    private function event(string $type): SecurityEvent
    {
        return SecurityEvent::where('event_type', $type)->where('status', 'SUCCESS')->sole();
    }

    // --- API-25

    public function test_api25_super_admin_creates_an_inactive_tenant_with_an_invited_admin(): void
    {
        $token = $this->super();
        $response = $this->api('POST', 'tenants', $this->newTenant(['slug' => 'GAMMA']), $token)->assertCreated()
            ->assertJsonPath('data.status', 'INACTIVE')->assertJsonPath('data.slug', 'gamma')->assertJsonPath('data.subscription', null);
        $id = $response->json('data.id');
        $this->assertTrue(Str::isUuid($id));
        $first = $this->mailedToken();
        $this->assertStringNotContainsString($first, $response->getContent());
        $admin = Tenant::find($id)->users()->sole();
        $this->assertSame(['TENANT_ADMIN', null], [$admin->role->code, $admin->password]);
        $this->assertSame($id, $this->event('TENANT_CREATED')->tenant_id);

        $activate = fn ($t) => $this->api('POST', 'auth/activate', ['invitation_token' => $t, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        $activate($first)->assertForbidden(); // sans abonnement, rien ne s'ouvre
        $this->api('POST', 'subscriptions', ['tenant_id' => $id, 'plan_id' => $this->plan()->id, 'billing_cycle' => 'MONTHLY',
            'payment_reference' => 'VIR-1'], $token)->assertCreated()->assertJsonPath('data.status', 'ACTIVE');
        $this->assertSame(Tenant::ACTIVE, Tenant::find($id)->status);
        $activate($first)->assertUnauthorized(); // remplacé par une invitation fraîche
        $activate($this->mailedToken())->assertOk();
        $this->login($admin)->assertOk();
    }

    public function test_api25_is_atomic_validated_and_reserved_to_the_platform(): void
    {
        $token = $this->super();
        $tenant = $this->tenant();
        $this->api('POST', 'tenants', $this->newTenant())->assertUnauthorized();
        $this->api('POST', 'tenants', $this->newTenant(), $this->accessToken($this->admin($tenant)))->assertForbidden();
        foreach ([['name' => 'x'], ['slug' => 'pas valide'], ['slug' => 'platform'], ['email' => 'x'], ['contact_email' => 'x'], ['status' => 'ACTIVE']] as $bad) {
            $this->api('POST', 'tenants', $this->newTenant($bad), $token)->assertUnprocessable()->assertJsonValidationErrors(array_key_first($bad));
        }
        $this->api('POST', 'tenants', $this->newTenant(['slug' => 'acme']), $token)->assertConflict()->assertJsonPath('code', 'SLUG_ALREADY_USED');
        $this->api('POST', 'tenants', $this->newTenant(['contact_email' => 'admin@acme.com']), $token)->assertConflict()->assertJsonPath('code', 'EMAIL_ALREADY_USED');
        $this->assertDatabaseMissing('tenants', ['slug' => 'gamma']); // aucun reste après l'échec
    }

    // --- API-27 / API-28

    public function test_api27_shows_a_tenant_only_to_those_allowed(): void
    {
        $acme = $this->tenant();
        $beta = $this->tenant('beta');
        $admin = $this->accessToken($this->admin($acme));
        foreach ([$admin, $this->super()] as $token) {
            $response = $this->api('GET', "tenants/{$acme->id}", token: $token)->assertOk()->assertJsonPath('data.slug', 'acme')
                ->assertJsonPath('data.status', 'ACTIVE')->assertJsonPath('data.subscription.status', 'ACTIVE');
            $this->assertStringNotContainsString('hash', $response->getContent());
        }
        $absent = $this->api('GET', 'tenants/'.Str::uuid(), token: $admin)->assertNotFound()->getContent();
        $this->assertSame($absent, $this->api('GET', "tenants/{$beta->id}", token: $admin)->assertNotFound()->getContent());
        $this->assertDatabaseHas('security_events', ['event_type' => 'CROSS_TENANT_ATTEMPT', 'actor_id' => $this->admin($acme)->id]);
        $this->api('GET', "tenants/{$acme->id}", token: $this->accessToken($this->member($acme)))->assertForbidden();
        $this->api('GET', 'tenants/123', token: $admin)->assertUnprocessable();
        $this->api('GET', "tenants/{$acme->id}")->assertUnauthorized();
        $this->api('GET', 'tenants/'.Tenant::where('is_platform', true)->value('id'), token: $this->super())->assertNotFound();
    }

    public function test_api28_updates_only_name_and_email(): void
    {
        $acme = $this->tenant();
        $beta = $this->tenant('beta');
        $token = $this->accessToken($this->admin($acme));
        $patch = fn ($id, $body, $t = null) => $this->api('PATCH', "tenants/$id", $body, $t ?? $token);
        $patch($acme->id, ['name' => 'Acme Congo', 'email' => ' INFO@acme.com '])->assertOk()
            ->assertJsonPath('data.name', 'Acme Congo')->assertJsonPath('data.email', 'info@acme.com');
        $event = $this->event('TENANT_UPDATED');
        $this->assertSame([$acme->id, $this->admin($acme)->id], [$event->tenant_id, $event->actor_id]);
        foreach ([[], ['slug' => 'x'], ['status' => 'SUSPENDED'], ['plan_id' => 'x'], ['max_users' => 99], ['is_platform' => true], ['name' => null]] as $bad) {
            $patch($acme->id, $bad)->assertUnprocessable();
        }
        $patch($beta->id, ['name' => 'Pirate'])->assertNotFound();
        $patch($acme->id, ['name' => 'Pirate'], $this->accessToken($this->member($acme)))->assertForbidden();
        $patch($beta->id, ['name' => 'Beta 2'], $this->super())->assertOk();
        $this->assertSame(['Acme Congo', 'Beta 2'], [$acme->refresh()->name, $beta->refresh()->name]);
    }

    // --- API-29

    public function test_api29_suspension_closes_one_tenant_and_is_reversible(): void
    {
        $acme = $this->tenant();
        $beta = $this->tenant('beta');
        $a = $this->login($this->admin($acme))->json('data');
        $b = $this->accessToken($this->admin($beta));
        $status = fn ($s, $t = null, $id = null) => $this->api('PATCH', 'tenants/'.($id ?? $acme->id).'/status', ['status' => $s, 'reason' => 'Impayé'], $t ?? $this->super());

        $status('SUSPENDED', $a['access_token'])->assertForbidden();
        $status('SUSPENDED')->assertOk()->assertJsonPath('data.status', 'SUSPENDED');
        $this->api('GET', 'auth/me', token: $a['access_token'])->assertUnauthorized();
        $this->api('POST', 'auth/refresh', ['refresh_token' => $a['refresh_token']])->assertUnauthorized();
        $this->login($this->admin($acme))->assertForbidden();
        $this->api('GET', 'auth/me', token: $b)->assertOk();
        $this->assertSame(['ACTIVE', 'SUSPENDED', 'Impayé'], array_values($this->event('TENANT_STATUS_CHANGED')->context));
        $this->assertDatabaseHas('users', ['tenant_id' => $acme->id]);

        $status('SUSPENDED')->assertConflict()->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
        $status('INACTIVE')->assertUnprocessable();
        $status('ACTIVE')->assertOk();
        $this->login($this->admin($acme))->assertOk();
        $status('ACTIVE', id: $this->signup('gamma')->json('data.id'))->assertConflict(); // jamais payée

        $status('SUSPENDED')->assertOk();
        $this->current($acme)->update(['ends_at' => now()->subMinute()]);
        $status('ACTIVE')->assertConflict()->assertJsonPath('code', 'SUBSCRIPTION_INACTIVE');
        $status('ACTIVE', id: (string) Str::uuid())->assertNotFound();
    }

    // --- API-30

    public function test_api30_tenant_request_stays_pending_until_the_platform_confirms(): void
    {
        $this->super();
        $acme = $this->tenant();
        $token = $this->accessToken($this->admin($acme));
        $plan = $this->plan(50);
        $body = ['plan_id' => $plan->id, 'billing_cycle' => 'ANNUAL', 'payment_reference' => 'DIT-PAYE'];
        $create = fn ($with = [], $t = null) => $this->api('POST', 'subscriptions', $with + $body, $t ?? $token);

        $create()->assertConflict()->assertJsonPath('code', 'SUBSCRIPTION_ALREADY_ACTIVE');
        $this->api('POST', 'subscriptions/'.$this->current($acme)->id.'/cancel', [], $token)->assertOk();
        $end = $this->current($acme)->ends_at;
        foreach ([['tenant_id' => $acme->id], ['amount' => 1], ['max_users' => 9], ['billing_cycle' => 'WEEKLY'], ['plan_id' => (string) Str::uuid()]] as $bad) {
            $create($bad)->assertUnprocessable();
        }
        $hidden = SubscriptionPlan::create(['code' => 'INT', 'name' => 'Interne', 'max_users' => 1, 'price_monthly' => 0, 'price_annual' => 0, 'currency' => 'USD', 'is_public' => false]);
        $create(['plan_id' => $hidden->id])->assertUnprocessable();
        $create(t: $this->accessToken($this->member($acme)))->assertForbidden();

        $response = $create()->assertCreated()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.max_users', 50)
            ->assertJsonPath('data.starts_at', null)->assertJsonPath('data.declared_payment_reference', 'DIT-PAYE');
        $this->assertEquals(100, $response->json('data.amount')); // prix annuel du plan
        $this->assertStringContainsString('demande un abonnement', implode($this->mails()));
        $create()->assertConflict()->assertJsonPath('code', 'SUBSCRIPTION_ALREADY_PENDING');

        $this->api('POST', "tenants/{$acme->id}/approve", ['payment_reference' => 'VIR-9'], $this->super())->assertOk();
        $new = Subscription::find($response->json('data.id'));
        $this->assertSame('ACTIVE', $new->status);
        $this->assertTrue($new->starts_at->equalTo($end)); // commence quand la période payée se termine
        $this->assertTrue($new->ends_at->equalTo($end->copy()->addYear()));
        $this->event('SUBSCRIPTION_ACTIVATED');
        $this->travelTo($end->copy()->addDay());
        $this->assertSame(50, $acme->currentSubscription()->max_users);
    }

    public function test_api30_a_payment_reference_serves_once(): void
    {
        $token = $this->super();
        $plan = $this->plan();
        $ids = [];
        foreach (['one', 'two'] as $slug) {
            $ids[] = $this->api('POST', 'tenants', $this->newTenant(['slug' => $slug, 'contact_email' => "$slug@x.com"]), $token)->json('data.id');
        }
        $create = fn ($id, $ref) => $this->api('POST', 'subscriptions', ['tenant_id' => $id, 'plan_id' => $plan->id, 'billing_cycle' => 'MONTHLY', 'payment_reference' => $ref], $token);
        $create($ids[0], 'VIR-1')->assertCreated();
        $create($ids[1], 'VIR-1')->assertConflict()->assertJsonPath('code', 'PAYMENT_ALREADY_USED');
        $this->assertSame([1, 'INACTIVE'], [Subscription::count(), Tenant::find($ids[1])->status]);
        $create((string) Str::uuid(), 'VIR-2')->assertUnprocessable();
        $this->api('POST', 'subscriptions', ['plan_id' => $plan->id, 'billing_cycle' => 'MONTHLY'], $token)->assertUnprocessable();
        $create($ids[1], null)->assertCreated()->assertJsonPath('data.status', 'PENDING');
    }

    // --- API-31 / API-35

    public function test_api31_current_reflects_the_real_end_of_rights(): void
    {
        $this->super();
        $acme = $this->tenant();
        $this->tenant('beta');
        $admin = $this->accessToken($this->admin($acme));
        $get = fn ($t = null) => $this->api('GET', 'subscriptions/current', token: $t ?? $admin);
        $get()->assertOk()->assertJsonPath('data.tenant_id', $acme->id)->assertJsonPath('data.status', 'ACTIVE')->assertJsonPath('data.pending', null)
            ->assertJsonStructure(['data' => ['plan' => ['id', 'code', 'name'], 'billing_cycle', 'amount', 'currency', 'starts_at', 'ends_at', 'auto_renew', 'max_users', 'access_ends_at', 'days_remaining']]);
        $this->api('GET', 'subscriptions/current?tenant_id=x', token: $admin)->assertUnprocessable();
        $get($this->accessToken($this->member($acme)))->assertForbidden();
        $get($this->super())->assertForbidden();
        $this->current($acme)->update(['ends_at' => now()->subSecond()]);
        $get()->assertForbidden()->assertJsonPath('code', 'SUBSCRIPTION_INACTIVE');
        $this->api('GET', "tenants/{$acme->id}", token: $this->super())->assertJsonPath('data.subscription.status', 'EXPIRED');
    }

    public function test_api35_usage_counts_reserved_seats_and_flags_overuse(): void
    {
        $acme = $this->tenant(max: 4);
        $this->member($this->tenant('beta'), 'x@beta.com');
        $token = $this->accessToken($this->admin($acme));
        $this->member($acme)->update(['status' => 'SUSPENDED']);
        $this->member($acme, 'old@acme.com')->update(['status' => 'DEACTIVATED']);
        $create = fn ($email) => $this->api('POST', 'users', ['first_name' => 'Nina', 'last_name' => 'Nouvelle', 'email' => $email, 'role_id' => $this->role($acme)->id], $token);
        $create('n@acme.com')->assertCreated();
        $usage = fn () => $this->api('GET', 'subscriptions/usage', token: $token)->assertOk()->json('data');
        $this->assertSame(['max_users' => 4, 'used_users' => 3, 'remaining_users' => 1, 'over_quota' => false], $usage());
        $this->current($acme)->update(['max_users' => 2]);
        $this->assertSame(['max_users' => 2, 'used_users' => 3, 'remaining_users' => 0, 'over_quota' => true], $usage());
        $create('m@acme.com')->assertConflict()->assertJsonPath('code', 'USER_LIMIT_REACHED');
        $this->api('GET', 'subscriptions/usage', token: $this->accessToken($this->member($acme, 'z@acme.com')))->assertForbidden();
    }

    // --- API-32

    public function test_api32_renewal_adds_a_period_without_losing_paid_days(): void
    {
        $acme = $this->tenant();
        $first = $this->current($acme);
        $renew = fn ($body, $t = null, $id = null) => $this->api('POST', 'subscriptions/'.($id ?? $first->id).'/renew', $body, $t ?? $this->super());
        $renew(['billing_cycle' => 'WEEKLY'])->assertUnprocessable();
        $renew(['billing_cycle' => 'ANNUAL', 'payment_reference' => 'VIR-1'])->assertOk()->assertJsonPath('data.status', 'SCHEDULED');
        $renew(['payment_reference' => 'VIR-1'])->assertConflict()->assertJsonPath('code', 'PAYMENT_ALREADY_USED');
        $this->assertSame(2, $acme->subscriptions()->count());
        $this->assertSame($acme->id, $this->event('SUBSCRIPTION_ACTIVATED')->tenant_id);
        $end = $first->ends_at->copy()->addYear();
        $this->api('GET', 'subscriptions/current', token: $this->accessToken($this->admin($acme)))
            ->assertJsonPath('data.id', $first->id)->assertJsonPath('data.access_ends_at', $end->toJSON());
        $this->travelTo($end->copy()->subDay());
        $this->login($this->admin($acme))->assertOk();
        $this->travel(2)->days();
        $this->login($this->admin($acme))->assertForbidden();

        // Expiré : la nouvelle période part d'aujourd'hui, et la plateforme peut rouvrir l'accès.
        $this->super = null;
        $this->super = $this->accessToken(User::where('email', 'root@example.com')->first());
        $renew(['payment_reference' => 'VIR-2'])->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->login($this->admin($acme))->assertOk();
    }

    public function test_api32_tenant_renewal_waits_for_a_trusted_confirmation(): void
    {
        $acme = $this->tenant();
        $beta = $this->tenant('beta');
        $token = $this->accessToken($this->admin($acme));
        $url = 'subscriptions/'.$this->current($acme)->id;
        $this->api('POST', "$url/renew", ['payment_reference' => 'DIT-PAYE'], $this->accessToken($this->admin($beta)))->assertNotFound();
        $id = $this->api('POST', "$url/renew", ['payment_reference' => 'DIT-PAYE'], $token)->assertStatus(202)->assertJsonPath('data.status', 'PENDING')->json('data.id');
        $this->api('POST', "$url/renew", [], $token)->assertConflict();
        $this->api('POST', "subscriptions/$id/renew", [], $token)->assertConflict()->assertJsonPath('code', 'SUBSCRIPTION_NOT_RENEWABLE');
        $this->api('GET', 'subscriptions/current', token: $token)->assertJsonPath('data.pending.id', $id);

        $this->api('POST', "$url/payment", [], $token)->assertConflict(); // déjà payé
        $payment = Payment::find($this->api('POST', "subscriptions/$id/payment", [], $token)->assertOk()->json('data.id'));
        $this->api('POST', 'payments/webhook/sandbox', ['payment_id' => $payment->id, 'status' => 'PAID'])->assertOk();
        $this->assertSame('PENDING', Subscription::find($id)->status); // fausse notification
        SandboxGateway::simulate($payment, Payment::PAID);
        foreach (range(1, 2) as $i) {
            $this->api('POST', 'payments/webhook/sandbox', ['payment_id' => $payment->id])->assertOk();
        }
        $this->assertSame(['ACTIVE', 'PAID'], [Subscription::find($id)->status, $payment->refresh()->status]);
        $this->assertSame(2, $acme->subscriptions()->count());
        $this->assertTrue(Subscription::find($id)->starts_at->equalTo($this->current($acme)->ends_at));
    }

    public function test_api32_renewal_does_not_reopen_a_suspended_tenant(): void
    {
        $acme = $this->tenant();
        $acme->update(['status' => Tenant::SUSPENDED]);
        $this->api('POST', 'subscriptions/'.$this->current($acme)->id.'/renew', ['payment_reference' => 'VIR-1'], $this->super())->assertOk();
        $this->assertSame(Tenant::SUSPENDED, $acme->refresh()->status);
        $this->login($this->admin($acme))->assertForbidden();
    }

    // --- API-33

    public function test_api33_cancellation_keeps_rights_until_the_paid_end(): void
    {
        $acme = $this->tenant();
        $beta = $this->tenant('beta');
        $token = $this->accessToken($this->admin($acme));
        $first = $this->current($acme);
        $pending = $this->api('POST', "subscriptions/{$first->id}/renew", [], $token)->json('data.id');
        $cancel = fn ($t) => $this->api('POST', "subscriptions/{$first->id}/cancel", ['reason' => 'Trop cher'], $t);
        $cancel($this->accessToken($this->admin($beta)))->assertNotFound();
        $cancel($this->accessToken($this->member($acme)))->assertForbidden();
        $response = $cancel($token)->assertOk()->assertJsonPath('data.status', 'CANCELLED')->assertJsonPath('data.auto_renew', false)
            ->assertJsonPath('data.access_ends_at', $first->ends_at->toJSON());
        $this->travel(1)->hours();
        $this->assertSame($response->json(), $cancel($this->accessToken($this->admin($acme)))->assertOk()->json());
        $this->assertSame('Trop cher', $this->event('SUBSCRIPTION_CANCELLED')->context['reason']);
        $this->assertSame('CANCELLED', Subscription::find($pending)->status);
        $this->login($this->admin($acme))->assertOk();
        $this->travelTo($first->ends_at->copy()->addMinute());
        $this->login($this->admin($acme))->assertForbidden();
        $ended = $this->current($beta);
        $this->api('POST', "subscriptions/{$ended->id}/cancel", [], $this->super())->assertConflict()->assertJsonPath('code', 'SUBSCRIPTION_ENDED');
    }
}
