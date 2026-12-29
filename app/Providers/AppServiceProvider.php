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

        if ($this->app->isProduction() && config('lesnormes.payment.provider') === 'sandbox') {
            throw new RuntimeException('PAYMENT_PROVIDER=sandbox est interdit en production.');
        }
        // Le transport « log » écrirait jetons et OTP en clair dans les journaux (QA-04).
        if ($this->app->isProduction() && config('mail.default') === 'log') {
            throw new RuntimeException('MAIL_MAILER=log est interdit en production.');
        }
    }
}
