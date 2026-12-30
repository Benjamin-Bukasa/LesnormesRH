<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($proxies = config('lesnormes.trusted_proxies')) {
            TrustProxies::at(explode(',', $proxies));
        }

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('signup', fn (Request $request) => Limit::perHour(10)->by('signup:'.$request->ip()));

        // Sans APP_KEY, l'application n'est pas encore configurée (« composer install » après un clone).
        if ($this->app->isProduction() && config('app.key')) {
            $this->assertSafeProduction();
        }
    }

    /** Refuse de démarrer avec un réglage de développement. */
    private function assertSafeProduction(): void
    {
        $error = match (true) {
            config('app.debug') => 'APP_DEBUG doit valoir false en production.',
            // Le transport « log » écrirait jetons et OTP en clair dans les journaux (QA-04).
            config('mail.default') === 'log' => 'MAIL_MAILER=log est interdit en production.',
            config('lesnormes.payment.provider') === 'sandbox' => 'PAYMENT_PROVIDER=sandbox est interdit en production.',
            default => null,
        };
        if ($error !== null) {
            throw new RuntimeException($error);
        }
    }
}
