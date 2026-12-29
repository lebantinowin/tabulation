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
        RateLimiter::for('superadmin-password', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()->id)
                ->response(function (Request $request, array $headers) {
                    $message = 'Too many attempts. Wait a minute and try again.';

                    return $request->expectsJson()
                        ? response()->json(['message' => $message], 429, $headers)
                        : to_route('superadmin.site-admin')->withErrors(['current_password' => $message]);
                });
        });
    }
}
