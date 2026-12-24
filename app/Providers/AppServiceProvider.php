<?php

namespace App\Providers;

use App\Auth\NikniqProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Facades\Socialite;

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
        Socialite::extend('nikniq', fn ($app) => Socialite::buildProvider(NikniqProvider::class, config('services.nikniq'))
            ->scopes(config('services.nikniq.scopes', [])));

        // Signed-in play: generous, but stops scripted request floods. A named limiter keeps its own counter.
        RateLimiter::for('play', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
    }
}
