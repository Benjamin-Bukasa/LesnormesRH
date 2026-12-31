<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\AuthSession;
use App\Models\RefreshToken;
use App\Models\SecurityEvent;
use App\Models\SecurityToken;
use App\Models\Tenant;
use App\Services\AccountService;
use App\Services\Secrets;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function activateWith(string $token, string $password = self::PASSWORD, ?string $confirmation = null)
    {
        return $this->api('POST', 'auth/activate', ['invitation_token' => $token, 'password' => $password,
            'password_confirmation' => $confirmation ?? $password]);
    }

    private function pendingUser(Tenant $tenant)
    {
        $user = $tenant->users()->create(['first_name' => 'Pia', 'last_name' => 'Pending', 'email' => 'pia@acme.com',
            'role_id' => $this->role($tenant)->id]);
        app(AccountService::class)->invite($user);

        return $user->refresh();
    }

    // --- API-02

    public function test_api02_activation_sets_argon2id_password_once_and_returns_no_token(): void
    {
        $user = $this->pendingUser($this->tenant());
        $token = $this->mailedToken();

        $response = $this->activateWith($token)->assertOk();
        $this->assertSame(['message'], array_keys($response->json()));
        $user->refresh();
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertStringStartsWith('$argon2id$', $user->password);

        $this->activateWith($token)->assertUnauthorized();
        $this->login($user)->assertOk();
    }

    public function test_api02_rejects_invalid_expired_revoked_tokens_and_weak_passwords(): void
    {
        $user = $this->pendingUser($this->tenant());
        $first = $this->mailedToken();
        $this->activateWith('inconnu')->assertUnauthorized();
        $this->activateWith($first, 'trop court')->assertUnprocessable();
        $this->activateWith($first, str_repeat('a', 129))->assertUnprocessable();
        $this->activateWith($first, self::PASSWORD, 'différent')->assertUnprocessable();

        app(AccountService::class)->invite($user);
        $this->activateWith($first)->assertUnauthorized();

        $second = $this->mailedToken();
        $this->travel(25)->hours();
        $this->activateWith($second)->assertUnauthorized();
        $this->assertSame(UserStatus::Pending, $user->refresh()->status);
    }

    public function test_api02_requires_usable_tenant_and_a_token_of_the_right_purpose(): void
    {
        $tenant = $this->tenant();
        $this->pendingUser($tenant);
        $token = $this->mailedToken();
        $this->api('POST', 'auth/reset-password', ['reset_token' => $token, 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD])->assertUnauthorized();
        $tenant->update(['status' => Tenant::SUSPENDED]);
        $this->activateWith($token)->assertForbidden();
        $tenant->update(['status' => Tenant::ACTIVE]);
        $this->activateWith($token)->assertOk(); // le refus n'a pas consommé le jeton
    }

    // --- API-03

    public function test_api03_login_without_2fa_returns_both_tokens(): void
    {
        $user = $this->admin($this->tenant());
        $response = $this->login($user)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.two_factor_required', false)->assertJsonPath('data.expires_in', 900)
            ->assertJsonStructure(['data' => ['access_token', 'refresh_token', 'token_type']]);
        $this->assertNotNull($user->refresh()->last_login_at);
        $this->assertDatabaseHas('security_events', ['event_type' => 'LOGIN', 'status' => 'SUCCESS', 'user_id' => $user->id]);
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $response->json('data.refresh_token')]);
    }

    public function test_api03_credential_errors_are_identical(): void
    {
        $tenant = $this->tenant();
        $this->pendingUser($tenant);
        $attempt = fn ($slug, $email, $password) => $this->api('POST', 'auth/login',
            ['tenant_slug' => $slug, 'email' => $email, 'password' => $password])->assertUnauthorized()->getContent();
        $expected = $attempt('acme', 'admin@acme.com', 'mauvais');
        $this->assertSame($expected, $attempt('acme', 'absent@acme.com', self::PASSWORD));
        $this->assertSame($expected, $attempt('inconnue', 'admin@acme.com', self::PASSWORD));
        $this->assertSame($expected, $attempt('acme', 'pia@acme.com', self::PASSWORD));
        $this->assertDatabaseHas('security_events', ['event_type' => 'LOGIN', 'status' => 'FAILURE', 'user_id' => $this->admin($tenant)->id]);
    }

    public function test_api03_same_email_in_two_tenants_stays_isolated(): void
    {
        $a = $this->tenant('acme');
        $b = $this->tenant('beta');
        $user = $this->member($b, 'admin@acme.com');
        $user->update(['password' => self::NEW_PASSWORD]);
        $this->login($user, self::PASSWORD)->assertUnauthorized();
        $token = $this->login($user, self::NEW_PASSWORD)->json('data.access_token');
        $this->api('GET', 'auth/me', token: $token)->assertJsonPath('data.tenant.id', $b->id);
        $this->assertNotSame($a->id, $b->id);
    }

    public function test_api03_blocks_inactive_account_tenant_and_subscription(): void
    {
        $tenant = $this->tenant();
        $user = $this->admin($tenant);
        $user->update(['status' => UserStatus::Suspended]);
        $this->login($user)->assertForbidden()->assertJsonPath('code', 'ACCOUNT_INACTIVE');
        $user->update(['status' => UserStatus::Active]);
        $tenant->update(['status' => Tenant::SUSPENDED]);
        $this->login($user)->assertForbidden()->assertJsonPath('code', 'TENANT_INACTIVE');
        $tenant->update(['status' => Tenant::ACTIVE]);
        $this->travel(32)->days();
        $this->login($user)->assertForbidden()->assertJsonPath('code', 'SUBSCRIPTION_INACTIVE');
    }

    public function test_api03_blocks_after_five_failures_even_with_the_right_password(): void
    {
        $user = $this->admin($this->tenant());
        foreach (range(1, 5) as $i) {
            $this->login($user, 'mauvais')->assertUnauthorized();
        }
        $this->login($user)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->travel(16)->minutes();
        $this->login($user)->assertOk();
    }

    public function test_api03_limits_by_ip_across_accounts(): void
    {
        foreach (range(1, 30) as $i) {
            $this->api('POST', 'auth/login', ['tenant_slug' => 'x', 'email' => "u$i@x.com", 'password' => 'x'])->assertUnauthorized();
        }
        $this->api('POST', 'auth/login', ['tenant_slug' => 'x', 'email' => 'u31@x.com', 'password' => 'x'])->assertTooManyRequests();
    }

    // --- API-04

    public function test_api04_logout_only_closes_the_referenced_session(): void
    {
        $tenant = $this->tenant();
        $user = $this->admin($tenant);
        $one = $this->login($user)->json('data');
        $two = $this->login($user)->json('data');
        $other = $this->accessToken($this->member($tenant));

        $this->api('POST', 'auth/logout', ['refresh_token' => $one['refresh_token']], $other)->assertUnauthorized();
        $this->api('POST', 'auth/logout', [], $one['access_token'])->assertUnprocessable();
        $this->api('POST', 'auth/logout', ['refresh_token' => $one['refresh_token']], $one['access_token'])->assertOk();

        $this->api('GET', 'auth/me', token: $one['access_token'])->assertUnauthorized();
        $this->api('POST', 'auth/refresh', ['refresh_token' => $one['refresh_token']])->assertUnauthorized();
        $this->api('GET', 'auth/me', token: $two['access_token'])->assertOk();
        $this->assertDatabaseHas('security_events', ['event_type' => 'LOGOUT', 'status' => 'SUCCESS']);
    }

    // --- API-12 / API-13

    public function test_api12_response_never_reveals_the_account(): void
    {
        $this->tenant();
        $ask = fn ($email) => $this->api('POST', 'auth/forgot-password', ['email' => $email])
            ->assertStatus(202)->getContent();
        $before = count($this->mails());
        $this->assertSame($ask('absent@acme.com'), $ask('absent@inconnue.com'));
        $this->assertCount($before, $this->mails());
        $this->assertSame($ask('absent@acme.com'), $ask('admin@acme.com'));
        $this->assertCount($before + 1, $this->mails());
        $this->api('POST', 'auth/forgot-password', ['email' => 'pas-un-email'])->assertUnprocessable();
    }

    public function test_api12_the_email_alone_is_enough_and_each_account_gets_its_own_link(): void
    {
        $beta = $this->tenant('beta');
        $acme = $this->tenant('acme');
        $inAcme = $this->admin($acme);
        $inBeta = $this->member($beta, $inAcme->email);
        $before = count($this->mails());
        $this->api('POST', 'auth/forgot-password', ['email' => strtoupper($inAcme->email)])->assertStatus(202);
        $links = [];
        foreach (array_slice($this->mails(), $before) as $mail) {
            preg_match('/#token=(\S+)/', $mail, $token);
            preg_match('/pour vous connecter : (\S+)/', $mail, $slug);
            $links[$slug[1]] = $token[1];
        }
        $this->assertEqualsCanonicalizing(['acme', 'beta'], array_keys($links));
        $this->api('POST', 'auth/reset-password', ['reset_token' => $links['beta'], 'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD])->assertOk();
        $this->login($inBeta, self::NEW_PASSWORD)->assertOk();
        $this->login($inAcme)->assertOk(); // l'autre compte n'a pas changé
    }

    public function test_api12_requests_are_limited(): void
    {
        $this->tenant();
        $ask = fn () => $this->api('POST', 'auth/forgot-password', ['email' => 'admin@acme.com']);
        foreach (range(1, 3) as $i) {
            $ask()->assertStatus(202);
        }
        $ask()->assertTooManyRequests();
    }

    public function test_api13_reset_is_single_use_and_closes_all_sessions(): void
    {
        $user = $this->admin($this->tenant());
        $user->update(['two_factor_enabled' => false]);
        $access = $this->accessToken($user);
        $this->api('POST', 'auth/forgot-password', ['email' => $user->email]);
        $token = $this->mailedToken();
        $body = ['reset_token' => $token, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];

        $this->login($user)->assertOk(); // l'ancien mot de passe reste valable d'ici là
        $this->api('POST', 'auth/reset-password', ['password_confirmation' => 'x'] + $body)->assertUnprocessable();
        $this->api('POST', 'auth/reset-password', $body)->assertOk();
        $this->api('POST', 'auth/reset-password', $body)->assertUnauthorized();
        $this->api('GET', 'auth/me', token: $access)->assertUnauthorized();
        $this->login($user)->assertUnauthorized();
        $this->login($user, self::NEW_PASSWORD)->assertOk();
        $this->assertStringContainsString("vient d'être modifié", implode($this->mails()));
    }

    public function test_api13_token_expires_after_15_minutes(): void
    {
        $user = $this->admin($this->tenant());
        $this->api('POST', 'auth/forgot-password', ['email' => $user->email]);
        $token = $this->mailedToken();
        $this->travel(16)->minutes();
        $this->api('POST', 'auth/reset-password', ['reset_token' => $token, 'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD])->assertUnauthorized();
    }

    // --- API-14

    public function test_api14_change_password_keeps_only_the_current_session(): void
    {
        $user = $this->admin($this->tenant());
        $current = $this->accessToken($user);
        $other = $this->accessToken($user);
        $body = ['current_password' => self::PASSWORD, 'new_password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];
        $this->api('PATCH', 'auth/change-password', ['current_password' => 'faux'] + $body, $current)->assertUnauthorized();
        $this->api('PATCH', 'auth/change-password', ['password_confirmation' => 'faux'] + $body, $current)->assertUnprocessable();
        $this->api('PATCH', 'auth/change-password', $body, $current)->assertOk();
        $this->api('GET', 'auth/me', token: $current)->assertOk();
        $this->api('GET', 'auth/me', token: $other)->assertUnauthorized();
        $this->login($user, self::NEW_PASSWORD)->assertOk();
        $this->assertDatabaseHas('security_events', ['event_type' => 'PASSWORD_CHANGED', 'user_id' => $user->id]);
    }

    // --- API-15

    public function test_api15_refresh_rotates_and_reuse_closes_the_session(): void
    {
        $first = $this->login($this->admin($this->tenant()))->json('data');
        $second = $this->api('POST', 'auth/refresh', ['refresh_token' => $first['refresh_token']])->assertOk()->json('data');
        $this->api('GET', 'auth/me', token: $second['access_token'])->assertOk();

        $this->api('POST', 'auth/refresh', ['refresh_token' => $first['refresh_token']])->assertUnauthorized();
        $this->api('POST', 'auth/refresh', ['refresh_token' => $second['refresh_token']])->assertUnauthorized();
        $this->api('GET', 'auth/me', token: $second['access_token'])->assertUnauthorized();
        $this->assertDatabaseHas('security_events', ['event_type' => 'REFRESH_TOKEN_REUSED']);
    }

    public function test_api15_rechecks_expiry_account_tenant_and_2fa(): void
    {
        $tenant = $this->tenant();
        $user = $this->admin($tenant);
        $refresh = fn ($t) => $this->api('POST', 'auth/refresh', ['refresh_token' => $t]);
        $token = $this->login($user)->json('data.refresh_token');

        $tenant->update(['status' => Tenant::SUSPENDED]);
        $refresh($token)->assertForbidden();
        $tenant->update(['status' => Tenant::ACTIVE, 'two_factor_required' => true]);
        $refresh($token)->assertUnauthorized()->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');
        $tenant->update(['two_factor_required' => false]);
        $this->travel(8)->days();
        $refresh($token)->assertUnauthorized();
    }

    // --- API-16 / API-17 / QA

    public function test_api16_me_exposes_profile_without_secrets(): void
    {
        $user = $this->admin($this->tenant());
        $response = $this->api('GET', 'auth/me', token: $this->accessToken($user))->assertOk()
            ->assertJsonPath('data.id', $user->id)->assertJsonPath('data.tenant.slug', 'acme')
            ->assertJsonPath('data.role.code', 'TENANT_ADMIN')->assertJsonPath('data.two_factor.enabled', false);
        $this->assertContains('users.create', $response->json('data.permissions'));
        $this->assertStringNotContainsString('password', $response->getContent());
        $this->assertStringNotContainsString('hash', $response->getContent());
    }

    public function test_api17_logs_are_personal_filtered_and_paginated(): void
    {
        $tenant = $this->tenant();
        $user = $this->admin($tenant);
        $this->accessToken($this->member($tenant));
        $token = $this->accessToken($user);
        $this->travel(5)->seconds();
        $this->login($user, 'mauvais');

        $all = $this->api('GET', 'auth/security/logs', token: $token)->assertOk();
        $this->assertSame('FAILURE', $all->json('data.0.status'));
        $this->assertSame(SecurityEvent::where('user_id', $user->id)->count(), $all->json('meta.total'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT[\d:.]+Z$/', $all->json('data.0.created_at'));
        $this->api('GET', 'auth/security/logs?limit=1&event_type=LOGIN', token: $token)->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
        $this->api('GET', 'auth/security/logs?from=2100-01-01', token: $token)->assertJsonCount(0, 'data');
        foreach (['limit=101', 'page=0', 'from=abc', 'from=2026-02-01&to=2026-01-01', 'user_id=x'] as $query) {
            $this->api('GET', "auth/security/logs?$query", token: $token)->assertUnprocessable();
        }
    }

    public function test_qa01_rejects_forged_expired_and_missing_jwt(): void
    {
        $user = $this->admin($this->tenant());
        $token = $this->accessToken($user);
        $session = AuthSession::first();
        $claims = ['iss' => config('lesnormes.jwt.issuer'), 'aud' => 'lesnormesrh-api', 'sub' => $user->id,
            'tid' => $user->tenant_id, 'sid' => $session->id, 'exp' => time() + 900];
        $none = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=').'.'.explode('.', $token)[1].'.';
        foreach ([null, 'abc', $none, $token.'x', JWT::encode($claims, str_repeat('k', 40), 'HS256'),
            JWT::encode(['tid' => $this->tenant('beta')->id] + $claims, Secrets::key('jwt'), 'HS256')] as $bad) {
            $this->api('GET', 'auth/me', token: $bad)->assertUnauthorized();
        }
        $this->api('GET', 'auth/me', token: $token)->assertOk();
        $this->travel(16)->minutes();
        $this->api('GET', 'auth/me', token: $token)->assertUnauthorized();
    }

    public function test_qa03_unknown_fields_https_and_404_are_handled(): void
    {
        $this->api('POST', 'auth/login', ['tenant_slug' => 'a', 'email' => 'a@a.com', 'password' => 'x', 'admin' => true])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['admin']]);
        $this->api('GET', 'inconnue')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        config(['lesnormes.force_https' => true]);
        $this->api('POST', 'auth/login')->assertForbidden()->assertJsonPath('code', 'HTTPS_REQUIRED');
    }

    public function test_qa04_no_secret_is_stored_in_clear(): void
    {
        $user = $this->admin($this->tenant());
        $user->tenant->update(['two_factor_required' => true]);
        $challenge = $this->login($user)->json('data.challenge_token');
        $data = $this->api('POST', 'auth/2fa/verify', ['challenge_token' => $challenge, 'otp' => $this->mailedOtp()])->json('data');
        $dump = '';
        foreach (['users', 'security_events', 'security_tokens', 'otp_challenges', 'refresh_tokens', 'auth_sessions'] as $table) {
            $dump .= json_encode(DB::table($table)->get());
        }
        foreach ([$challenge, $data['refresh_token'], $data['access_token'], $this->mailedToken(), self::PASSWORD] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
        $this->assertNotSame(0, RefreshToken::count() + SecurityToken::count());
    }

    public function test_qa04_queued_mail_payload_is_encrypted(): void
    {
        $user = $this->admin($this->tenant());
        config(['queue.default' => 'database']);
        $this->api('POST', 'auth/forgot-password', ['email' => $user->email])->assertStatus(202);
        // Deux tâches successives : recherche du compte, puis envoi de l'email.
        foreach ([$user->email, $user->id] as $private) {
            $payload = DB::table('jobs')->value('payload');
            $this->assertNotNull($payload);
            $this->assertStringNotContainsString($private, $payload);
            $this->artisan('queue:work', ['--once' => true, 'connection' => 'database']);
        }
        $this->assertDatabaseHas('security_tokens', ['purpose' => 'PASSWORD_RESET', 'delivery_status' => 'SENT']);
    }
}
