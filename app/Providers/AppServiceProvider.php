<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $trustedProxies = config('app.trusted_proxies');
        if ($trustedProxies !== null && $trustedProxies !== '') {
            TrustProxies::at($trustedProxies === '*' ? '*' : explode(',', (string) $trustedProxies));
        }

        if (
            config('app.force_https', false) ||
            request()->isSecure() ||
            request()->header('x-forwarded-proto') === 'https'
        ) {
            URL::forceScheme('https');
        }
    }
}
