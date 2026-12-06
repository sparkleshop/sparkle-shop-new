<?php

namespace App\Providers;

use App\Support\CustomerIdentity;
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
        RateLimiter::for('orders', function (Request $request): Limit {
            $token = $request->cookie(CustomerIdentity::COOKIE, 'guest');

            return Limit::perHour(5)->by($token.'|'.$request->ip());
        });
        RateLimiter::for('owner-login', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email', 'guest'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
