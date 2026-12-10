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
        RateLimiter::for('academic-login', function (Request $request): array {
            $email = $request->input('email');
            $account = is_string($email) ? mb_strtolower(trim($email)) : '';
            $ip = $request->ip();

            return [
                Limit::perMinute(40)->by($ip),
                Limit::perMinute(5)->by($ip.'|'.hash('sha256', $account)),
            ];
        });

        RateLimiter::for('academic-assistant', fn (Request $request) => Limit::perMinute(12)->by($request->user()?->id ?? $request->ip()));
    }
}
