<?php

declare(strict_types=1);

use App\Jobs\CheckWatchedDomain;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

function demoNames(string $email): array
{
    return User::query()->where('email', $email)->sole()->watchedDomains()->orderBy('id')->pluck('name')->all();
}

it('seeds the two verified demo users with their domains, each new row queued', function (): void {
    Queue::fake();

    $this->seed(DatabaseSeeder::class);

    expect(User::query()->orderBy('email')->pluck('email')->all())->toBe(['demo@example.com', 'other@example.com']);

    foreach (DemoSeeder::DOMAINS as $email => $names) {
        $user = User::query()->where('email', $email)->sole();

        expect($user->hasVerifiedEmail())->toBeTrue()
            ->and(Hash::check(DemoSeeder::PASSWORD, $user->password))->toBeTrue()
            ->and(demoNames($email))->toBe($names)
            ->and($user->watchedDomains()->whereNull('check_queued_at')->count())->toBe(0);
    }

    Queue::assertPushed(CheckWatchedDomain::class, 10);
});

it('adds and queues nothing when it runs again', function (): void {
    Queue::fake();
    $this->seed(DemoSeeder::class);

    $this->seed(DemoSeeder::class);

    expect(User::query()->count())->toBe(2)
        ->and(demoNames('demo@example.com'))->toBe(DemoSeeder::DOMAINS['demo@example.com'])
        ->and(demoNames('other@example.com'))->toBe(DemoSeeder::DOMAINS['other@example.com']);
    Queue::assertPushed(CheckWatchedDomain::class, 10);
});
