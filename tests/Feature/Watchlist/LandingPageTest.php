<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('renders the landing page as Domain Watchlist for a guest', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('<title>Domain Watchlist</title>', escape: false)
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->component('welcome')
            ->where('name', 'Domain Watchlist')
            ->where('auth.user', null));
});

it('renders the landing page for a signed-in user, who gets Open watchlist', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->component('welcome')
            ->where('auth.user.id', $user->id));
});

// No frontend test runner (validation.md V13): this reads the page's source, so it proves the words and the
// links are there, not that the browser shows them; the end-to-end suite covers that.
it('carries the copy deck words and links in the landing page source', function (): void {
    $source = (string) file_get_contents(resource_path('js/pages/welcome.tsx'));

    expect($source)->toContain('Domain Watchlist')
        ->toContain('Log in')->toContain('href={login()}')
        ->toContain('Register')->toContain('href={register()}')
        ->toContain('Open watchlist')->toContain('href={watchlist()}');
});
