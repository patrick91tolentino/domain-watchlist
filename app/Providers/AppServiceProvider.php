<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        // PHP's built-in server sends it on every response, including ones no middleware sees (T13).
        header_remove('X-Powered-By');

        $this->configureDefaults();
        $this->configureRateLimiters();
    }

    /**
     * The named limiters from the rate-limit table in a1-requirements.md (T10, T12).
     */
    protected function configureRateLimiters(): void
    {
        RateLimiter::for('watchlist-reads', fn(Request $request): Limit => Limit::perMinute(
            config()->integer('watchlist.limits.reads_per_minute'),
        )->by((string) $request->user()?->id));

        RateLimiter::for('watchlist-writes', fn(Request $request): Limit => Limit::perMinute(
            config()->integer('watchlist.limits.writes_per_minute'),
        )->by((string) $request->user()?->id));

        RateLimiter::for('registration', fn(Request $request): Limit => Limit::perHour(
            config()->integer('watchlist.limits.registrations_per_hour'),
        )->by((string) $request->ip()));

        // One global key, so a job carries nothing but its row id (T18).
        RateLimiter::for('rdap', fn(): Limit => Limit::perMinute(
            config()->integer('watchlist.limits.lookups_per_minute'),
        )->by('rdap'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn(): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
