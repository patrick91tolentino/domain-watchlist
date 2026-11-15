<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

it('names each watchlist route and throttles it with its limiter', function (string $name, string $method, string $limiter): void {
    $route = Route::getRoutes()->getByName($name);

    expect($route?->uri())->toBe('watchlist')
        ->and($route?->methods())->toContain($method)
        ->and($route?->gatherMiddleware())->toContain('auth', 'verified', "throttle:{$limiter}");
})->with([
    ['watchlist.index', 'GET', 'watchlist-reads'],
    ['watchlist.store', 'POST', 'watchlist-writes'],
    ['watchlist.destroy', 'DELETE', 'watchlist-writes'],
]);

it('sends guests to the login page', function (): void {
    $this->get('/watchlist')->assertRedirect(route('login'));
});

it('sends unverified users to verify their email first', function (): void {
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/watchlist')
        ->assertRedirect(route('verification.notice'));
});

it('renders the watchlist page for a verified user', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/watchlist')
        ->assertOk()
        ->assertInertia(fn(AssertableInertia $page) => $page->component('watchlist/index'));
});

it('reads every limiter number from the config', function (string $limiter, string $key, int $perMinute): void {
    $user = User::factory()->create();
    $request = Request::create('/watchlist');
    $request->setUserResolver(fn() => $user);

    $limit = RateLimiter::limiter($limiter)($request);

    expect($limit)->toBeInstanceOf(Limit::class)
        ->and($limit->maxAttempts)->toBe(config()->integer("watchlist.limits.{$key}"))
        ->and($limit->decaySeconds)->toBe($perMinute);
})->with([
    ['watchlist-reads', 'reads_per_minute', 60],
    ['watchlist-writes', 'writes_per_minute', 60],
    ['registration', 'registrations_per_hour', 3600],
    ['rdap', 'lookups_per_minute', 60],
]);

it('keys the watchlist limiters by user and the lookup limiter globally', function (): void {
    $user = User::factory()->create();
    $request = Request::create('/watchlist');
    $request->setUserResolver(fn() => $user);

    expect(RateLimiter::limiter('watchlist-writes')($request)->key)->toBe((string) $user->id)
        ->and(RateLimiter::limiter('rdap')(new stdClass())->key)->toBe('rdap');
});
