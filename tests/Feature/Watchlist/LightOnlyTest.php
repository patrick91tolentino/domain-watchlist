<?php

declare(strict_types=1);

use App\Models\User;

it('has no Appearance settings page any more', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/settings/appearance')
        ->assertNotFound();
});

it('renders light only, with the SVG favicon alone', function (): void {
    $html = (string) $this->withCookie('appearance', 'dark')->get('/login')->getContent();

    expect($html)->toContain('color-scheme: light')
        ->toContain('<link rel="icon" href="/favicon.svg" type="image/svg+xml">')
        ->not->toContain('class="dark"')
        ->not->toContain('favicon.ico')
        ->not->toContain('apple-touch-icon');
});
