<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        RateLimiter::for('control_panel', function (Request $request) {
            $maxPerMinute = max(1, (int) config('control_panel.rate_limit_per_minute', 120));
            $key = (string) $request->header('X-Control-Key-Id', $request->ip());

            return Limit::perMinute($maxPerMinute)->by('control_panel:' . $key);
        });
    }
}
