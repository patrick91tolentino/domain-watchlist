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

// A source check, since there's no frontend test runner: nothing may switch to dark any more.
it('has no theme switch left in the frontend', function (): void {
    $sources = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js')));
    $offenders = [];

    foreach ($sources as $file) {
        $path = $file->getPathname();
        $generated = str_contains($path, '/js/routes/') || str_contains($path, '/js/actions/');

        if ($file->isFile() && ! $generated && str_contains((string) file_get_contents($path), 'useAppearance')) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([])
        ->and(resource_path('js/hooks/use-appearance.tsx'))->not->toBeFile();
});
