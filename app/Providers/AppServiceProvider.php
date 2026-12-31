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
        $this->assertKnownTimezone(config('app.timezone'));

        $this->app->singleton(\App\Support\Settings::class);
    }

    // PHP ignores an unknown zone with only a notice and stays on UTC, while Carbon and the
    // scheduler accept an offset such as +03:00: times would be stored hours off. Stop instead.
    private function assertKnownTimezone(mixed $timezone): void
    {
        if (! in_array($timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            throw new \RuntimeException(sprintf(
                'APP_TIMEZONE "%s" is not a time zone name. Set a name such as Asia/Amman in .env (an offset such as +03:00 belongs in DB_TIMEZONE). '
                . 'If the configuration is cached, also delete bootstrap/cache/config.php: php artisan config:clear does not run while this is wrong.',
                is_scalar($timezone) ? $timezone : get_debug_type($timezone)
            ));
        }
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
