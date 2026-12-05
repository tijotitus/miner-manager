<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Pool changes redirect real hash power (and money), so throttle per user,
        // with a per-IP fallback. Exceeding the limit returns HTTP 429.
        RateLimiter::for('pool-updates', function (Request $request) {
            return [
                Limit::perMinute(10)->by('pool-user:'.$request->user()?->id),
                Limit::perMinute(30)->by('pool-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('miner-create', function (Request $request) {
            return Limit::perMinute(20)->by('miner-create:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('avatar-uploads', function (Request $request) {
            return Limit::perMinute(5)->by('avatar:'.($request->user()?->id ?: $request->ip()));
        });
    }
}
