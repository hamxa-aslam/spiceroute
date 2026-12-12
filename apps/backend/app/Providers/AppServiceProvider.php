<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($throttleKey)->response(function () {
                return response()->json([
                    'message' => 'Too many login attempts. Please try again later.',
                ], 429);
            });
        });

        RateLimiter::for('tokens', function (Request $request) {
            $throttleKey = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($throttleKey)->response(function () {
                return response()->json([
                    'message' => 'Too many token requests. Please try again later.',
                ], 429);
            });
        });

        RateLimiter::for('register', function (Request $request) {
            $throttleKey = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($throttleKey)->response(function () {
                return response()->json([
                    'message' => 'Too many registration attempts. Please try again later.',
                ], 429);
            });
        });

        // Backend authority: every ability is granted only by a persisted permission
        // (or the Owner role). Frontend visibility never grants access.
        Gate::before(function (User $user, string $ability): ?bool {
            // Only named permissions bypass policies; policy methods such as
            // `delete` or `syncPermissions` must still run their invariant checks.
            if (! in_array($ability, PermissionCatalog::names(), true)) {
                return null;
            }

            return $user->hasPermission($ability) ? true : null;
        });
    }
}
