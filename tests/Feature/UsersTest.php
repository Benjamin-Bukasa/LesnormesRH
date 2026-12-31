<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UsersTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private string $token;

    private function boot(int $max = 10): void
    {
        $this->tenant = $this->tenant('acme', $max);
        $this->admin = $this->admin($this->tenant);
        $this->token = $this->accessToken($this->admin);
    }

    private function body(array $with = []): array
    {
        return $with + ['first_name' => 'Nina', 'last_name' => 'Nouvelle', 'email' => 'nina@acme.com',
            'role_id' => $this->role($this->tenant)->id];
    }

    private function patch_(User|string $user, string $path, array $body)
    {
        return $this->api('PATCH', 'users/'.(is_string($user) ? $user : $user->id).$path, $body, $this->token);
    }

    public static function creationRoutes(): array
    {
        return [['users'], ['auth/register']];
    }

    // --- API-01 / API-18

    #[DataProvider('creationRoutes')]
    public function test_api01_18_creates_a_pending_account_with_an_invitation(string $route): void
    {
        $this->boot();
        $employee = Employee::create(['tenant_id' => $this->tenant->id]);
        $response = $this->api('POST', $route, $this->body(['email' => ' NINA@Acme.com ', 'phone_number' => '+243812345678',
            'employee_id' => $employee->id]), $this->token)->assertCreated()
            ->assertJsonPath('data.status', 'PENDING_ACTIVATION')->assertJsonPath('data.email', 'nina@acme.com')
            ->assertJsonPath('data.created_by', $this->admin->id)->assertJsonPath('data.tenant_id', $this->tenant->id)
            ->assertJsonPath('data.invitation.status', 'SENT');
        $this->assertTrue(Str::isUuid($response->json('data.id')));
        $this->assertStringNotContainsString($this->mailedToken(), $response->getContent());
        $this->assertNull(User::find($response->json('data.id'))->password);
        $this->assertDatabaseHas('security_events', ['event_type' => 'ACCOUNT_CREATED', 'actor_id' => $this->admin->id]);
        $this->login(User::find($response->json('data.id')))->assertUnauthorized();
    }

    #[DataProvider('creationRoutes')]
    public function test_api01_requires_jwt_and_permission(string $route): void
    {
        $this->boot();
        $this->api('POST', $route, $this->body())->assertUnauthorized();
        $this->api('POST', $route, $this->body(), $this->accessToken($this->member($this->tenant)))->assertForbidden();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_api01_refuses_forbidden_and_invalid_fields(): void
    {
        $this->boot();
        foreach ([['tenant_id' => 'x'], ['password' => 'x'], ['status' => 'ACTIVE'], ['permissions' => []], ['first_name' => 'A'],
            ['last_name' => str_repeat('a', 101)], ['email' => 'nope'], ['phone_number' => '0812'], ['role_id' => 'x'],
            ['role_id' => (string) Str::uuid()], ['employee_id' => (string) Str::uuid()]] as $bad) {
            $this->api('POST', 'users', $this->body($bad), $this->token)->assertUnprocessable()
                ->assertJsonStructure(['errors' => [array_key_first($bad)]]);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_api01_cross_tenant_role_and_employee_are_refused_and_audited(): void
    {
        $this->boot();
        $other = $this->tenant('beta');
        $employee = Employee::create(['tenant_id' => $other->id]);
        $this->api('POST', 'users', $this->body(['role_id' => $this->role($other)->id]), $this->token)->assertUnprocessable();
        $this->api('POST', 'users', $this->body(['employee_id' => $employee->id]), $this->token)->assertUnprocessable();
        $this->assertSame(2, SecurityEvent::where('event_type', 'CROSS_TENANT_ATTEMPT')->count());
    }

    public function test_api01_role_cannot_exceed_the_creator_rights(): void
    {
        $this->boot();
        $limited = $this->tenant->roles()->create(['code' => 'RH', 'name' => 'RH', 'permissions' => ['users.create', 'users.assign_role', 'users.change_status']]);
        $hr = $this->member($this->tenant, 'rh@acme.com');
        $hr->update(['role_id' => $limited->id]);
        $token = $this->accessToken($hr);
        $adminRole = $this->role($this->tenant, Role::TENANT_ADMIN)->id;
        $this->api('POST', 'users', $this->body(['role_id' => $adminRole]), $token)->assertForbidden();
        $this->api('POST', 'users', $this->body(), $token)->assertCreated();
        $this->api('PATCH', "users/{$hr->id}/role", ['role_id' => $adminRole], $token)->assertForbidden();
        $this->api('PATCH', "users/{$this->admin->id}/status", ['status' => 'SUSPENDED'], $token)->assertForbidden();
    }

    public function test_api01_quota_counts_pending_and_suspended_but_not_deactivated(): void
    {
        $this->boot(max: 3);
        $employee = $this->member($this->tenant);
        $this->patch_($employee, '/status', ['status' => 'SUSPENDED'])->assertOk();
        $this->api('POST', 'users', $this->body(), $this->token)->assertCreated();
        $this->api('POST', 'users', $this->body(['email' => 'b@acme.com']), $this->token)->assertConflict()->assertJsonPath('code', 'USER_LIMIT_REACHED');
        $this->patch_($employee, '/status', ['status' => 'DEACTIVATED'])->assertOk();
        $this->api('POST', 'users', $this->body(['email' => 'b@acme.com']), $this->token)->assertCreated();
    }

    public function test_api01_email_is_unique_on_the_whole_platform(): void
    {
        $this->boot();
        $this->api('POST', 'users', $this->body(), $this->token)->assertCreated();
        $taken = fn ($response) => $response->assertConflict()->assertJsonPath('code', 'EMAIL_ALREADY_USED');
        $taken($this->api('POST', 'users', $this->body(['email' => 'NINA@acme.com']), $this->token));

        $beta = $this->tenant('beta');
        $taken($this->api('POST', 'users', $this->body(['email' => 'nina@acme.com', 'role_id' => $this->role($beta)->id]),
            $this->accessToken($this->admin($beta))));
        $taken($this->api('POST', 'tenants/register', ['name' => 'Gamma', 'slug' => 'gamma', 'email' => 'contact@gamma.com',
            'contact_first_name' => 'Nina', 'contact_last_name' => 'Double', 'contact_email' => 'nina@acme.com',
            'plan_id' => $this->plan()->id, 'billing_cycle' => 'MONTHLY', 'payment_method' => 'MANUAL']));
        $this->assertDatabaseMissing('tenants', ['slug' => 'gamma']);

        $this->expectException(QueryException::class);
        $this->member($beta, 'nina@acme.com');
    }

    public function test_api01_expired_or_cancelled_subscription(): void
    {
        $this->boot();
        $subscription = $this->tenant->subscriptions()->first();
        $subscription->update(['status' => 'CANCELLED']); // période payée encore en cours
        $this->api('POST', 'users', $this->body(), $this->token)->assertCreated();
        $subscription->update(['ends_at' => now()->subMinute()]);
        $this->api('POST', 'users', $this->body(['email' => 'b@acme.com']), $this->token)->assertForbidden()->assertJsonPath('code', 'SUBSCRIPTION_INACTIVE');
        $this->assertDatabaseCount('users', 2);
    }

    public function test_api01_mail_failure_keeps_the_account_pending_and_allows_resend(): void
    {
        $this->boot();
        config(['queue.default' => 'database']);
        $id = $this->api('POST', 'users', $this->body(), $this->token)->assertCreated()
            ->assertJsonPath('data.invitation.status', 'QUEUED')->json('data.id');
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('SMTP indisponible'));
        foreach (range(1, 3) as $i) {
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true]);
            $this->travel(1)->minutes();
        }
        $this->assertDatabaseHas('security_tokens', ['user_id' => $id, 'delivery_status' => 'FAILED']);
        $this->assertDatabaseHas('users', ['id' => $id, 'status' => 'PENDING_ACTIVATION']);
        $this->api('POST', "users/$id/invitation/resend", [], $this->token)->assertStatus(202)->assertJsonPath('data.invitation.status', 'QUEUED');
    }

    // --- API-19 / API-20

    public function test_api19_lists_only_own_tenant_with_filters(): void
    {
        $this->boot();
        $this->member($this->tenant('beta'), 'x@beta.com');
        $this->member($this->tenant);
        $this->api('GET', 'users', token: $this->token)->assertOk()->assertJsonPath('meta.total', 2)->assertJsonMissing(['email' => 'x@beta.com']);
        $this->api('GET', 'users?search=emp@&status=ACTIVE&role_id='.$this->role($this->tenant)->id, token: $this->token)->assertJsonPath('meta.total', 1);
        $this->api('GET', 'users?search=%25', token: $this->token)->assertJsonPath('meta.total', 0);
        $this->api('GET', 'users?limit=1&page=2', token: $this->token)->assertJsonCount(1, 'data')->assertJsonPath('meta.total_pages', 2);
        foreach (['limit=500', 'status=X', 'role_id=1', 'tenant_id=1', 'page=0'] as $query) {
            $this->api('GET', "users?$query", token: $this->token)->assertUnprocessable();
        }
        $this->api('GET', 'users', token: $this->accessToken($this->member($this->tenant, 'z@acme.com')))->assertForbidden();
    }

    public function test_api20_foreign_account_looks_absent(): void
    {
        $this->boot();
        $foreign = $this->member($this->tenant('beta'), 'x@beta.com');
        $this->api('GET', "users/{$this->admin->id}", token: $this->token)->assertOk()->assertJsonMissingPath('data.password');
        $this->api('GET', 'users/123', token: $this->token)->assertUnprocessable();
        $absent = $this->api('GET', 'users/'.Str::uuid(), token: $this->token)->assertNotFound()->getContent();
        $this->assertSame($absent, $this->api('GET', "users/{$foreign->id}", token: $this->token)->assertNotFound()->getContent());

        // Toutes les écritures sont isolées de la même façon.
        $this->patch_($foreign, '', ['first_name' => 'Pirate'])->assertNotFound();
        $this->patch_($foreign, '/status', ['status' => 'SUSPENDED'])->assertNotFound();
        $this->patch_($foreign, '/role', ['role_id' => $this->role($this->tenant)->id])->assertNotFound();
        $this->api('POST', "users/{$foreign->id}/invitation/resend", [], $this->token)->assertNotFound();
        $this->assertSame('Eli', $foreign->refresh()->first_name);
        $this->assertDatabaseHas('security_events', ['event_type' => 'CROSS_TENANT_ATTEMPT', 'actor_id' => $this->admin->id]);
    }

    // --- API-21

    public function test_api21_updates_only_allowed_fields(): void
    {
        $this->boot();
        $user = $this->member($this->tenant);
        $this->patch_($user, '', ['first_name' => 'Zoé', 'middle_name' => null])->assertOk()->assertJsonPath('data.first_name', 'Zoé');
        foreach ([[], ['email' => 'a@b.com'], ['status' => 'ACTIVE'], ['role_id' => 'x'], ['tenant_id' => 'x'], ['first_name' => null]] as $bad) {
            $this->patch_($user, '', $bad)->assertUnprocessable();
        }
        $this->patch_($user, '', ['employee_id' => Employee::create(['tenant_id' => $this->tenant('beta')->id])->id])->assertUnprocessable();
        $this->assertDatabaseHas('security_events', ['event_type' => 'ACCOUNT_UPDATED', 'user_id' => $user->id]);
    }

    // --- API-22

    public function test_api22_suspension_closes_sessions_and_can_be_reverted(): void
    {
        $this->boot();
        $user = $this->member($this->tenant);
        $access = $this->accessToken($user);
        $this->patch_($user, '/status', ['status' => 'SUSPENDED', 'reason' => 'Contrôle'])->assertOk();
        $this->api('GET', 'auth/me', token: $access)->assertUnauthorized();
        $this->login($user)->assertForbidden();
        $this->patch_($user, '/status', ['status' => 'SUSPENDED'])->assertConflict();
        $this->patch_($user, '/status', ['status' => 'ACTIVE'])->assertOk();
        $this->login($user)->assertOk();
        $event = SecurityEvent::where('event_type', 'ACCOUNT_STATUS_CHANGED')->oldest()->first();
        $this->assertSame('Contrôle', $event->context['reason']);
    }

    public function test_api22_refuses_invalid_transitions_and_the_last_admin(): void
    {
        $this->boot();
        $pending = $this->api('POST', 'users', $this->body(), $this->token)->json('data.id');
        $this->patch_($pending, '/status', ['status' => 'ACTIVE'])->assertConflict();
        $this->patch_($pending, '/status', ['status' => 'PENDING_ACTIVATION'])->assertUnprocessable();
        $this->patch_($pending, '/status', ['status' => 'DEACTIVATED'])->assertOk();
        $this->patch_($pending, '/status', ['status' => 'ACTIVE'])->assertConflict();
        $this->patch_($this->admin, '/status', ['status' => 'DEACTIVATED'])->assertConflict()->assertJsonPath('code', 'LAST_ADMIN');
        $second = $this->member($this->tenant, 'admin2@acme.com', Role::TENANT_ADMIN);
        $this->patch_($second, '/status', ['status' => 'DEACTIVATED'])->assertOk();
    }

    // --- API-23

    public function test_api23_role_change_is_immediate_and_closes_sessions(): void
    {
        $this->boot();
        $user = $this->member($this->tenant);
        $access = $this->accessToken($user);
        $adminRole = $this->role($this->tenant, Role::TENANT_ADMIN)->id;
        $this->patch_($user, '/role', ['role_id' => $adminRole])->assertOk()->assertJsonPath('data.role.code', 'TENANT_ADMIN');
        $this->api('GET', 'auth/me', token: $access)->assertUnauthorized();
        $this->api('GET', 'users', token: $this->accessToken($user))->assertOk();
        $this->patch_($user, '/role', ['role_id' => $adminRole])->assertConflict();
        $this->patch_($user, '/role', ['role_id' => $this->role($this->tenant)->id])->assertOk();
        $this->patch_($this->admin, '/role', ['role_id' => $this->role($this->tenant)->id])->assertConflict()->assertJsonPath('code', 'LAST_ADMIN');
    }

    // --- API-24

    public function test_api24_resend_revokes_the_previous_invitation_and_is_limited(): void
    {
        $this->boot(max: 2);
        $id = $this->api('POST', 'users', $this->body(), $this->token)->json('data.id');
        $old = $this->mailedToken();
        $resend = fn ($user) => $this->api('POST', "users/$user/invitation/resend", [], $this->token);
        $resend($id)->assertStatus(202); // quota plein : le renvoi reste possible
        $this->assertDatabaseCount('users', 2);
        $activate = fn ($t) => $this->api('POST', 'auth/activate', ['invitation_token' => $t, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        $activate($old)->assertUnauthorized();
        $activate($this->mailedToken())->assertOk();
        $resend($id)->assertConflict();
        $resend($id)->assertConflict();
        $resend($id)->assertTooManyRequests();
    }
}
