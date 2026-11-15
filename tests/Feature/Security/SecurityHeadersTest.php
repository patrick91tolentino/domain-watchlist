<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Vite;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    // The policy must not depend on whether a developer's Vite server happens to be running.
    app(Vite::class)->useHotFile(storage_path('framework/testing/no-vite-hot-file'));
});

function expectSecurityHeaders(TestResponse $response): void
{
    // In-process, PHP's own X-Powered-By never reaches the response object, so assertHeaderMissing below can't
    // fail; E12 (a real server) is the proof that it's gone.
    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeaderMissing('X-Powered-By');

    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect($policy)->toMatch(
        "/^default-src 'self'; script-src 'self' 'nonce-[A-Za-z0-9]{40}'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; "
        . "form-action 'self'; frame-ancestors 'none'$/",
    );
}

it('sends every security header on the login page', function (): void {
    expectSecurityHeaders($this->get('/login')->assertOk());
});

it('sends every header on responses the auth and throttle middleware answer, and on a 404', function (): void {
    expectSecurityHeaders($this->get('/watchlist')->assertRedirect(route('login')));
    expectSecurityHeaders($this->get('/no-such-page')->assertNotFound());

    $this->actingAs(User::factory()->create());

    foreach (range(1, config()->integer('watchlist.limits.reads_per_minute')) as $ignored) {
        $this->get(route('watchlist.index'));
    }
    expectSecurityHeaders($this->get(route('watchlist.index'))->assertTooManyRequests());

    foreach (range(1, config()->integer('watchlist.limits.writes_per_minute')) as $ignored) {
        $this->withHeader('X-Inertia', 'true')->delete(route('watchlist.destroy'), ['ids' => [1]]);
    }
    expectSecurityHeaders(
        $this->withHeader('X-Inertia', 'true')->delete(route('watchlist.destroy'), ['ids' => [1]])
            ->assertRedirect(route('watchlist.index')),
    );
});

it('sends every security header on the watchlist page', function (): void {
    expectSecurityHeaders($this->actingAs(User::factory()->create())->get('/watchlist')->assertOk());
});

it('gives every executable script tag the nonce from the policy', function (): void {
    $response = $this->get('/login');

    preg_match("/'nonce-([A-Za-z0-9]{40})'/", (string) $response->headers->get('Content-Security-Policy'), $policy);
    preg_match_all('/<script\b[^>]*>/', (string) $response->getContent(), $tags);
    $executable = array_filter($tags[0], fn(string $tag): bool => ! str_contains($tag, 'application/json'));

    expect($policy)->toHaveKey(1)
        ->and($executable)->not->toBeEmpty();

    foreach ($executable as $tag) {
        expect($tag)->toContain("nonce=\"{$policy[1]}\"");
    }
});

it('uses a new nonce for each response', function (): void {
    $first = $this->get('/login')->headers->get('Content-Security-Policy');
    $second = $this->get('/login')->headers->get('Content-Security-Policy');

    expect($first)->not->toBe($second);
});

it('loads no external font, and the build fetches none', function (): void {
    expect((string) $this->get('/login')->getContent())->not->toContain('fonts.bunny.net')
        ->not->toContain('instrument-sans');

    expect((string) file_get_contents(base_path('vite.config.ts')))->not->toContain('laravel-vite-plugin/fonts');
});

it('allows the Vite dev server only while its hot file exists', function (): void {
    $hotFile = tempnam(sys_get_temp_dir(), 'vite-hot');
    file_put_contents($hotFile, 'http://localhost:5173');
    app(Vite::class)->useHotFile($hotFile);

    $policy = (string) $this->get('/login')->headers->get('Content-Security-Policy');
    unlink($hotFile);

    expect($policy)->toContain("script-src 'self' 'nonce-")
        ->toContain('http://localhost:5173')
        ->toContain("connect-src 'self' http://localhost:5173 ws://localhost:5173");
});
