<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\E2eSeeder;
use Illuminate\Support\Facades\Hash;

it('seeds twelve verified end-to-end users with the demo password and no domains', function (): void {
    $this->seed(E2eSeeder::class);

    $users = User::query()->orderBy('id')->get();

    expect($users)->toHaveCount(12)
        ->and($users->first()?->email)->toBe('e2e-1@example.com')
        ->and($users->last()?->email)->toBe('e2e-12@example.com');

    foreach ($users as $user) {
        expect($user->hasVerifiedEmail())->toBeTrue()
            ->and(Hash::check('watchlist-demo', $user->password))->toBeTrue()
            ->and($user->watchedDomains()->count())->toBe(0);
    }
});

it('adds no duplicates when it runs twice', function (): void {
    $this->seed(E2eSeeder::class);
    $this->seed(E2eSeeder::class);

    expect(User::query()->count())->toBe(12);
});
