<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Jobs\RequestPasswordReset;
use App\Models\AuthSession;
use App\Models\OtpChallenge;
use App\Models\RefreshToken;
use App\Models\SecurityEvent;
use App\Models\SecurityToken;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\AccountService;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Critères d'acceptation non couverts par les autres classes, et réglages de production. */
class AuthCriteriaTest extends TestCase
{
    private function forgot(User $user): string
    {
        $this->api('POST', 'auth/forgot-password', ['email' => $user->email])->assertStatus(202);

        return $this->mailedToken();
    }

    private function reset(string $token)
    {
        return $this->api('POST', 'auth/reset-password', ['reset_token' => $token, 'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD]);
    }

    public function test_api01_18_new_accounts_follow_the_tenant_2fa_policy(): void
    {
        $tenant = $this->tenant();
        $token = $this->accessToken($this->admin($tenant));
        $id = $this->api('POST', 'users', ['first_name' => 'Nina', 'last_name' => 'Nouvelle', 'email' => 'nina@acme.com',
            'role_id' => $this->role($tenant)->id], $token)->assertCreated()->json('data.id');
        $tenant->update(['two_factor_required' => true]);
        $this->api('POST', 'auth/activate', ['invitation_token' => $this->mailedToken(), 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD])->assertOk();
        $this->login(User::find($id))->assertOk()->assertJsonPath('data.two_factor_required', true);
    }

    public function test_api02_05_a_deactivated_account_cannot_be_activated(): void
    {
        $tenant = $this->tenant();
        $admin = $this->admin($tenant);
        $user = $tenant->users()->create(['first_name' => 'Pia', 'last_name' => 'Pending', 'email' => 'pia@acme.com',
            'role_id' => $this->role($tenant)->id])->refresh();
        app(AccountService::class)->invite($user);
        $token = $this->mailedToken();
        app(AccountService::class)->changeStatus($admin, $user->id, UserStatus::Deactivated, null);
        $this->api('POST', 'auth/activate', ['invitation_token' => $token, 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD])->assertUnauthorized();
        $this->assertNull($user->refresh()->password);
    }

    public function test_api06_01_no_code_is_resent_to_a_suspended_account(): void
    {
        $user = $this->admin($this->tenant());
        $user->update(['two_factor_enabled' => true]);
        $challenge = $this->login($user)->json('data.challenge_token');
        $user->update(['status' => UserStatus::Suspended]);
        $this->travel(61)->seconds();
        $sent = count($this->mails());
        $this->api('POST', 'auth/2fa/resend', ['challenge_token' => $challenge])->assertUnauthorized();
        $this->assertCount($sent, $this->mails());
    }

    public function test_api06_05_every_code_sent_is_logged_without_the_code(): void
    {
        $user = $this->admin($this->tenant());
        $user->update(['two_factor_enabled' => true]);
        $challenge = $this->login($user)->json('data.challenge_token');
        $this->travel(61)->seconds();
        $before = SecurityEvent::where('user_id', $user->id)->count();
        $this->api('POST', 'auth/2fa/resend', ['challenge_token' => $challenge])->assertStatus(202);
        $this->assertGreaterThan($before, SecurityEvent::where('user_id', $user->id)->count());
        foreach (SecurityEvent::all() as $event) {
            $this->assertStringNotContainsString($this->mailedOtp(), json_encode($event->context ?? $event->metadata));
        }
    }

    public function test_api08_01_a_login_challenge_cannot_enable_2fa(): void
    {
        $tenant = $this->tenant();
        $user = $this->admin($tenant);
        $token = $this->accessToken($user);
        $tenant->update(['two_factor_required' => true]);
        $challenge = $this->login($user)->json('data.challenge_token');
        $otp = $this->mailedOtp();
        $tenant->update(['two_factor_required' => false]);
        $this->api('POST', 'auth/2fa/confirm', ['challenge_token' => $challenge, 'otp' => $otp], $token)->assertUnauthorized();
        $this->assertFalse($user->refresh()->two_factor_enabled);
    }

    public function test_api11_status_exposes_only_the_expected_fields(): void
    {
        $data = $this->api('GET', 'auth/2fa/status', token: $this->accessToken($this->admin($this->tenant())))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['enabled', 'method', 'required_by_tenant', 'enabled_at'], array_keys($data));
    }

    public function test_api08_api10_changes_are_notified_and_limits_apply(): void
    {
        $user = $this->admin($this->tenant());
        $token = $this->accessToken($user);
        $start = fn (string $uri) => $this->api('POST', $uri, ['password' => self::PASSWORD], $token)->assertStatus(202)->json('data.challenge_token');
        $confirm = fn (string $challenge) => $this->api('POST', 'auth/2fa/confirm', ['challenge_token' => $challenge, 'otp' => $this->mailedOtp()], $token);

        $expired = $start('auth/2fa/enable');
        $this->travel(301)->seconds();
        $confirm($expired)->assertUnauthorized();
        $confirm($start('auth/2fa/enable'))->assertOk();
        $this->assertStringContainsString('en deux étapes est activée', implode($this->mails()));

        $obsolete = $start('auth/2fa/disable/request');
        $challenge = $start('auth/2fa/disable/request');
        $body = ['password' => self::PASSWORD, 'otp' => $this->mailedOtp()];
        $this->api('POST', 'auth/2fa/disable', ['challenge_token' => $obsolete] + $body, $token)->assertUnauthorized();
        $this->api('POST', 'auth/2fa/disable', ['challenge_token' => $challenge] + $body, $token)->assertOk();
        $this->assertStringContainsString('en deux étapes est désactivée', implode($this->mails()));
        $this->assertSame(0, OtpChallenge::whereNull('consumed_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count());
        $this->assertDatabaseHas('security_events', ['event_type' => 'TWO_FACTOR_DISABLED', 'user_id' => $user->id]);
    }

    public function test_api12_01_the_request_does_the_same_work_for_unknown_accounts(): void
    {
        $user = $this->admin($this->tenant());
        Queue::fake();
        foreach ([$user->email, 'absent@acme.com'] as $email) {
            $this->api('POST', 'auth/forgot-password', ['email' => $email])->assertStatus(202);
        }
        Queue::assertPushed(RequestPasswordReset::class, 2);
        $this->assertDatabaseMissing('security_tokens', ['purpose' => 'PASSWORD_RESET']);
    }

    public function test_api13_03_04_reset_revokes_other_links_and_keeps_2fa(): void
    {
        $user = $this->admin($this->tenant());
        $user->update(['two_factor_enabled' => true]);
        $first = $this->forgot($user);
        $second = $this->forgot($user);
        $this->reset($first)->assertUnauthorized();
        $this->reset($second)->assertOk();
        $this->assertTrue($user->refresh()->two_factor_enabled);
        $this->login($user, self::NEW_PASSWORD)->assertJsonPath('data.two_factor_required', true);
        $event = SecurityEvent::where('event_type', 'PASSWORD_RESET_REQUESTED')->first();
        $this->assertSame('127.0.0.1', $event->ip_address);
    }

    public function test_api14_03_04_change_revokes_reset_links_and_notifies(): void
    {
        $user = $this->admin($this->tenant());
        $link = $this->forgot($user);
        $this->api('PATCH', 'auth/change-password', ['current_password' => self::PASSWORD, 'new_password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD], $this->accessToken($user))->assertOk();
        $this->reset($link)->assertUnauthorized();
        $this->assertStringContainsString("vient d'être modifié", implode($this->mails()));
    }

    public function test_cors_only_allows_the_configured_front(): void
    {
        $origin = fn (string $origin) => $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => $origin, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])->headers->get('Access-Control-Allow-Origin');
        config(['cors.allowed_origins' => ['https://app.example.com', 'https://autre.example.com']]);
        $this->assertSame('https://app.example.com', $origin('https://app.example.com'));
        $this->assertNull($origin('https://pirate.example.com'));
    }

    public function test_prune_removes_only_expired_data(): void
    {
        $user = $this->admin($this->tenant());
        $user->update(['two_factor_enabled' => true]);
        $this->login($user);
        $user->update(['two_factor_enabled' => false]);
        $this->login($user);
        $this->travel(9)->days();
        $live = $this->login($user);
        $live->assertOk();
        $events = SecurityEvent::count();
        $this->artisan('auth:prune')->assertSuccessful();
        $this->assertSame([1, 1, 0, 1], [AuthSession::count(), RefreshToken::count(), OtpChallenge::count(), SecurityToken::count()]);
        $this->assertSame($events, SecurityEvent::count());
        $this->api('GET', 'auth/me', token: $live->json('data.access_token'))->assertOk();
        $this->travel(31)->days();
        $this->artisan('auth:prune')->assertSuccessful();
        $this->assertSame(0, SecurityToken::count());
    }

    public function test_unsafe_production_settings_are_refused(): void
    {
        $this->app['env'] = 'production';
        $safe = ['app.debug' => false, 'mail.default' => 'smtp', 'lesnormes.payment.provider' => null,
            'lesnormes.frontend_url' => 'https://app.example.com'];
        config($safe);
        (new AppServiceProvider($this->app))->boot();
        foreach (['app.debug' => true, 'mail.default' => 'log', 'lesnormes.payment.provider' => 'sandbox',
            'lesnormes.frontend_url' => 'http://app.example.com'] as $key => $value) {
            config([$key => $value] + $safe);
            try {
                (new AppServiceProvider($this->app))->boot();
                $this->fail("$key aurait dû être refusé");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('production', $e->getMessage());
            }
        }
    }
}
