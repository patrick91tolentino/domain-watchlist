<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class E2eSeeder extends Seeder
{
    public const int USER_COUNT = 12;

    public const string PASSWORD = 'watchlist-demo';

    public function run(): void
    {
        // Hashed once: twelve bcrypt rounds at the default cost would slow every end-to-end start.
        $password = Hash::make(self::PASSWORD);

        foreach (range(1, self::USER_COUNT) as $number) {
            User::query()
                ->firstOrNew(['email' => "e2e-{$number}@example.com"])
                ->forceFill([
                    'name' => "E2E user {$number}",
                    'password' => $password,
                    'email_verified_at' => now(),
                ])
                ->save();
        }
    }
}
