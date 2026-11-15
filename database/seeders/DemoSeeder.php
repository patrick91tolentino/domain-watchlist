<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\AddDomainsToWatchlist;
use App\Models\User;
use App\Watchlist\DomainListParser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The local demo from A1's "Demo data". Idempotent: only rows that are new get added and queued.
 */
final class DemoSeeder extends Seeder
{
    public const string PASSWORD = 'watchlist-demo';

    /**
     * Real names only; the long one was confirmed unregistered (HTTP 404) before the build.
     *
     * @var array<string, list<string>>
     */
    public const array DOMAINS = [
        'demo@example.com' => [
            'google.com',
            'github.com',
            'laravel.com',
            'php.net',
            'sourceforge.net',
            'wikipedia.org',
            'mozilla.org',
            'ifviges9e95zj7moubsjnqp782r5.com',
        ],
        'other@example.com' => ['wikipedia.org', 'mozilla.org'],
    ];

    public function run(AddDomainsToWatchlist $addDomains, DomainListParser $parser): void
    {
        $extensions = array_values(array_filter(config()->array('watchlist.extensions'), 'is_string'));

        foreach (self::DOMAINS as $email => $names) {
            // Through the same action as a paste, so each new row is queued exactly as the app does it.
            $addDomains->handle($this->demoUser($email), $parser->parse(implode(' ', $names), $extensions));
        }
    }

    private function demoUser(string $email): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->forceFill([
                'name' => ucfirst(strstr($email, '@', true) ?: $email) . ' user',
                'password' => Hash::make(self::PASSWORD),
                'email_verified_at' => now(),
            ])->save();
        }

        return $user;
    }
}
