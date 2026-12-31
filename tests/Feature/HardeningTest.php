<?php

namespace Tests\Feature;

use App\Services\Throttle;
use Tests\TestCase;

/** Protections ajoutées après la revue de sécurité. */
class HardeningTest extends TestCase
{
    public function test_names_cannot_carry_links_or_new_lines_into_emails(): void
    {
        $valid = ['name' => 'Café & Fils S.A.R.L. (Kin)', 'slug' => 'cafe', 'email' => 'c@cafe.com', 'contact_first_name' => "J.P. N'Dïaye",
            'contact_last_name' => 'Mbo-Kabeya', 'contact_email' => 'jp@cafe.com', 'plan_id' => $this->plan()->id,
            'billing_cycle' => 'MONTHLY', 'payment_method' => 'MANUAL'];
        foreach (['name' => ['Gagnez https://evil.example', "Acme\nCliquez", 'www.evil.example', '<b>Acme</b>'],
            'contact_first_name' => ['evil.example', 'a https://evil.example', "Ada\nCliquez"],
            'contact_last_name' => ['www.evil']] as $field => $values) {
            foreach ($values as $value) {
                $this->travel(1)->hours();
                $this->api('POST', 'tenants/register', [$field => $value] + $valid)->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->travel(1)->hours();
        $this->api('POST', 'tenants/register', $valid)->assertCreated();
    }

    public function test_a_session_ends_after_thirty_days_even_when_active(): void
    {
        $user = $this->admin($this->tenant());
        $user->tenant->subscriptions()->update(['ends_at' => now()->addYear()]);
        $token = $this->login($user)->json('data.refresh_token');
        foreach (range(1, 4) as $i) {
            $this->travel(6)->days();
            $token = $this->api('POST', 'auth/refresh', ['refresh_token' => $token])->assertOk()->json('data.refresh_token');
        }
        $this->travel(5)->days();
        $token = $this->api('POST', 'auth/refresh', ['refresh_token' => $token])->assertOk()->json('data.refresh_token');
        $this->travel(2)->days();
        $this->api('POST', 'auth/refresh', ['refresh_token' => $token])->assertUnauthorized();
        $this->login($user)->assertOk();
    }

    public function test_request_limit_is_per_account_and_forged_tokens_do_not_escape_it(): void
    {
        $tenant = $this->tenant();
        $one = $this->accessToken($this->admin($tenant));
        $two = $this->accessToken($this->member($tenant));
        foreach (range(1, 120) as $i) {
            $this->api('GET', 'subscription-plans', token: $one)->assertOk();
        }
        $this->api('GET', 'auth/me', token: $one)->assertTooManyRequests()->assertJsonPath('code', 'RATE_LIMITED');
        $this->api('GET', 'auth/me', token: $two)->assertOk(); // même IP, autre compte
        foreach (range(1, 120) as $i) {
            $status = $this->api('GET', 'subscription-plans', token: "faux.jeton.$i")->status();
        }
        $this->assertSame(429, $status);
    }

    public function test_an_ipv6_block_counts_as_one_address(): void
    {
        $key = function (string $ip) {
            request()->server->set('REMOTE_ADDR', $ip);

            return Throttle::ip();
        };
        $this->assertSame($key('2001:db8:1:2::1'), $key('2001:db8:1:2:ffff::9'));
        $this->assertNotSame($key('2001:db8:1:2::1'), $key('2001:db8:1:3::1'));
        $this->assertSame('192.0.2.7', $key('192.0.2.7'));
        $this->assertSame('::ffff:192.0.2.7', $key('::ffff:192.0.2.7'));
    }

    public function test_input_that_postgresql_rejects_is_a_validation_error(): void
    {
        $token = $this->accessToken($this->admin($this->tenant()));
        foreach (['search=a%00b', 'search=%FF', 'page=9223372036854775807'] as $query) {
            $this->api('GET', "users?$query", token: $token)->assertUnprocessable();
        }
        $this->api('POST', 'auth/login', ['email' => "a\0@acme.com", 'password' => 'x'])->assertUnprocessable();
    }

    public function test_search_ignores_case_on_every_database(): void
    {
        $tenant = $this->tenant();
        $this->member($tenant);
        $token = $this->accessToken($this->admin($tenant));
        $this->api('GET', 'users?search=eLI', token: $token)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.first_name', 'Eli');
        $this->assertStringContainsString('LOWER(', (string) file_get_contents(app_path('Http/Controllers/TenantController.php')));
    }

    public function test_https_responses_ask_browsers_to_stay_on_https(): void
    {
        $this->getJson('https://localhost/api/v1/subscription-plans')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
