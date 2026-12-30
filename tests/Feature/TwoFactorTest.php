<?php

namespace Tests\Feature;

use App\Models\AuthSession;
use App\Models\OtpChallenge;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Secrets;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    private User $user;

    private function userWith2fa(bool $byTenant = false): User
    {
        $tenant = $this->tenant();
        $tenant->update(['two_factor_required' => $byTenant]);
        $this->user = $this->admin($tenant);
        $this->user->update(['two_factor_enabled' => ! $byTenant, 'two_factor_enabled_at' => now()]);

        return $this->user;
    }

    private function verify(string $challenge, ?string $otp = null)
    {
        return $this->api('POST', 'auth/2fa/verify', ['challenge_token' => $challenge, 'otp' => $otp ?? $this->mailedOtp()]);
    }

    private function fullLogin(User $user): string
    {
        return $this->verify($this->login($user)->json('data.challenge_token'))->assertOk()->json('data.access_token');
    }

    public function test_api03_login_returns_only_a_challenge(): void
    {
        $user = $this->userWith2fa();
        $data = $this->login($user)->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['two_factor_required', 'challenge_token', 'expires_in'], array_keys($data));
        $this->assertTrue($data['two_factor_required']);
        $this->assertDatabaseCount('auth_sessions', 0);
        $this->api('GET', 'auth/me', token: $data['challenge_token'])->assertUnauthorized();
    }

    public function test_api03_tenant_policy_forces_the_challenge(): void
    {
        $this->login($this->userWith2fa(byTenant: true))->assertOk()->assertJsonPath('data.two_factor_required', true)
            ->assertJsonMissingPath('data.access_token');
    }

    public function test_api05_otp_opens_a_session_once(): void
    {
        $challenge = $this->login($this->userWith2fa())->json('data.challenge_token');
        $this->verify($challenge)->assertOk()->assertJsonStructure(['data' => ['access_token', 'refresh_token', 'token_type', 'expires_in']]);
        $this->verify($challenge)->assertUnauthorized();
        $this->verify('inconnu')->assertUnauthorized();
        $this->verify($challenge, '12345')->assertUnprocessable();
    }

    public function test_api05_leading_zeros_are_kept(): void
    {
        $challenge = $this->login($this->userWith2fa())->json('data.challenge_token');
        $row = OtpChallenge::first();
        $row->update(['otp_hash' => Secrets::hashOtp($row->id, '000042')]);
        $this->api('POST', 'auth/2fa/verify', ['challenge_token' => $challenge, 'otp' => 42])->assertUnprocessable();
        $this->verify($challenge, '000042')->assertOk();
    }

    public function test_api05_challenge_expires_after_five_minutes(): void
    {
        $challenge = $this->login($this->userWith2fa())->json('data.challenge_token');
        $this->travel(301)->seconds();
        $this->verify($challenge)->assertUnauthorized();
    }

    public function test_api05_five_failures_lock_even_across_challenges_and_resends(): void
    {
        $user = $this->userWith2fa();
        $challenge = $this->login($user)->json('data.challenge_token');
        $this->verify($challenge, $this->wrongOtp())->assertUnauthorized();
        $this->verify($challenge, $this->wrongOtp())->assertUnauthorized();
        $this->travel(61)->seconds();
        $this->api('POST', 'auth/2fa/resend', ['challenge_token' => $challenge])->assertStatus(202);
        $this->verify($challenge, $this->wrongOtp())->assertUnauthorized();
        $challenge = $this->login($user)->json('data.challenge_token');
        $this->verify($challenge, $this->wrongOtp())->assertUnauthorized();
        $this->verify($challenge, $this->wrongOtp())->assertTooManyRequests()->assertJsonPath('code', 'OTP_LOCKED');

        $this->verify($challenge)->assertTooManyRequests(); // même le bon code
        $this->login($user)->assertTooManyRequests();
        $this->travel(16)->minutes();
        $this->verify($this->login($user)->json('data.challenge_token'))->assertOk();
    }

    public function test_api05_rechecks_account_and_tenant(): void
    {
        $user = $this->userWith2fa();
        $challenge = $this->login($user)->json('data.challenge_token');
        $user->tenant->update(['status' => Tenant::SUSPENDED]);
        $this->verify($challenge)->assertForbidden();
        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_api06_resend_replaces_the_code_and_is_limited(): void
    {
        $challenge = $this->login($this->userWith2fa())->json('data.challenge_token');
        $old = $this->mailedOtp();
        $resend = fn () => $this->api('POST', 'auth/2fa/resend', ['challenge_token' => $challenge]);
        $resend()->assertTooManyRequests()->assertJsonPath('code', 'OTP_RESEND_TOO_SOON');
        $this->travel(61)->seconds();
        $response = $resend()->assertStatus(202);
        $this->assertStringNotContainsString($this->mailedOtp(), $response->getContent());
        $this->assertStringNotContainsString('@', $response->getContent());
        if ($old !== $this->mailedOtp()) {
            $this->verify($challenge, $old)->assertUnauthorized();
        }
        $this->api('POST', 'auth/2fa/resend', ['challenge_token' => 'inconnu'])->assertUnauthorized();
        foreach (range(1, 3) as $i) {
            $this->travel(61)->seconds();
            $resend()->assertStatus(202);
        }
        $this->travel(61)->seconds();
        $resend()->assertTooManyRequests()->assertJsonPath('code', 'TOO_MANY_ATTEMPTS');
    }

    public function test_api06_resends_cannot_extend_the_challenge_beyond_its_cap(): void
    {
        config(['lesnormes.otp.max_sends' => 100]);
        $challenge = $this->login($this->userWith2fa())->json('data.challenge_token');
        foreach (range(1, 3) as $i) {
            $this->travel(280)->seconds();
            $this->api('POST', 'auth/2fa/resend', ['challenge_token' => $challenge])->assertStatus(202);
        }
        $this->travel(100)->seconds();
        $this->verify($challenge)->assertUnauthorized();
    }

    public function test_api07_08_enable_requires_password_then_code(): void
    {
        $tenant = $this->tenant();
        $user = $this->admin($tenant);
        $token = $this->accessToken($user);
        $otherSession = $this->accessToken($user);
        $this->api('POST', 'auth/2fa/enable', ['password' => 'faux'], $token)->assertUnauthorized();
        $challenge = $this->api('POST', 'auth/2fa/enable', ['password' => self::PASSWORD], $token)->assertStatus(202)->json('data.challenge_token');
        $this->assertFalse($user->refresh()->two_factor_enabled);
        $body = ['challenge_token' => $challenge, 'otp' => $this->mailedOtp()];

        $this->verify($challenge)->assertUnauthorized(); // mauvais motif
        $this->api('POST', 'auth/2fa/confirm', $body, $otherSession)->assertUnauthorized(); // autre session
        $this->api('POST', 'auth/2fa/confirm', $body, $token)->assertOk()->assertJsonPath('data.enabled', true);
        $this->api('GET', 'auth/2fa/status', token: $token)->assertOk()->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.method', 'EMAIL_OTP')->assertJsonPath('data.required_by_tenant', false);
        $this->assertNotNull($user->refresh()->two_factor_enabled_at);
        $this->api('POST', 'auth/2fa/enable', ['password' => self::PASSWORD], $token)->assertConflict();
        $this->api('GET', 'auth/me', token: $otherSession)->assertUnauthorized(); // session sans 2FA
        $this->assertDatabaseHas('security_events', ['event_type' => 'TWO_FACTOR_ENABLED']);
    }

    public function test_api09_10_disable_requires_password_and_code(): void
    {
        $user = $this->userWith2fa();
        $token = $this->fullLogin($user);
        $other = $this->fullLogin($user);
        $this->api('POST', 'auth/2fa/disable/request', ['password' => 'faux'], $token)->assertUnauthorized();
        $challenge = $this->api('POST', 'auth/2fa/disable/request', ['password' => self::PASSWORD], $token)->assertStatus(202)->json('data.challenge_token');
        $this->assertTrue($user->refresh()->two_factor_enabled);
        $body = ['password' => self::PASSWORD, 'challenge_token' => $challenge, 'otp' => $this->mailedOtp()];
        $this->api('POST', 'auth/2fa/disable', ['password' => 'faux'] + $body, $token)->assertUnauthorized();
        $this->api('POST', 'auth/2fa/disable', ['otp' => $this->wrongOtp()] + $body, $token)->assertUnauthorized();
        $this->api('POST', 'auth/2fa/disable', $body, $token)->assertOk();
        $this->assertFalse($user->refresh()->two_factor_enabled);
        $this->api('POST', 'auth/2fa/disable', $body, $token)->assertConflict();
        $this->api('GET', 'auth/me', token: $token)->assertOk();
        $this->api('GET', 'auth/me', token: $other)->assertUnauthorized();
    }

    public function test_api09_10_refused_when_the_tenant_requires_2fa(): void
    {
        $user = $this->userWith2fa(byTenant: true);
        $user->update(['two_factor_enabled' => true]);
        $token = $this->fullLogin($user);
        $this->api('POST', 'auth/2fa/disable/request', ['password' => self::PASSWORD], $token)->assertForbidden();
        $this->api('POST', 'auth/2fa/disable', ['password' => self::PASSWORD, 'challenge_token' => 'x', 'otp' => '123456'], $token)->assertForbidden();
    }

    public function test_api14_requires_a_recent_2fa(): void
    {
        $token = $this->fullLogin($this->userWith2fa());
        $body = ['current_password' => self::PASSWORD, 'new_password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];
        AuthSession::query()->update(['two_factor_verified_at' => now()->subHour()]);
        $this->api('PATCH', 'auth/change-password', $body, $token)->assertForbidden()->assertJsonPath('code', 'RECENT_TWO_FACTOR_REQUIRED');
        AuthSession::query()->update(['two_factor_verified_at' => now()]);
        $this->api('PATCH', 'auth/change-password', $body, $token)->assertOk();
    }
}
