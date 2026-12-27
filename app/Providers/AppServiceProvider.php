<?php

namespace App\Providers;

use App\Models\User;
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
        $this->app->singleton(\App\Support\Settings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (User::allPermissions() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // Per H-Mate installation, so one misbehaving installation cannot slow the others.
        RateLimiter::for('installation-api', function (Request $request) {
            $installation = $request->attributes->get('installation');

            return Limit::perMinute(config('tickets.api.requests_per_minute'))->by('installation:' . ($installation?->id ?? $request->ip()));
        });
    }
}
