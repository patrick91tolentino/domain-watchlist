<?php

declare(strict_types=1);

use Illuminate\Foundation\Vite;

it('renders pages from the build even while a Vite dev server is running', function (): void {
    expect(app(Vite::class)->hotFile())->not->toBe(public_path('hot'));
});
