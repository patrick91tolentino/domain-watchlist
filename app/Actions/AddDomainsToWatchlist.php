<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\CheckWatchedDomain;
use App\Models\User;
use App\Models\WatchedDomain;
use App\Watchlist\DomainName;
use App\Watchlist\ParsedDomainList;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Adds a parsed paste to the user's list and queues a check per new row (A1, "Pasted lists").
 */
final readonly class AddDomainsToWatchlist
{
    // SQLite fails a second writer with "database is locked"; a retry then sees the first one's rows.
    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private ConnectionInterface $database,
        private Dispatcher $bus,
    ) {}

    public static function listFullMessage(int $perUser, int $listed, int $new): string
    {
        $verb = $new === 1 ? 'is' : 'are';

        return "This would take your list over {$perUser} domains (you have {$listed}, and {$new} {$verb} new).";
    }

    /**
     * @return array{added: int, alreadyListed: int, invalid: list<array{entry: string, reason: string}>, rejectedInput: string}
     */
    public function handle(User $user, ParsedDomainList $list): array
    {
        $names = array_map(fn(DomainName $name): string => $name->name, $list->names);
        $added = $this->database->transaction(fn(): int => $this->addNew($user, $names), self::TRANSACTION_ATTEMPTS);

        return [
            'added' => $added,
            'alreadyListed' => count($names) - $added,
            'invalid' => $this->invalidEntries($list),
            'rejectedInput' => implode("\n", array_column($list->rejected, 'entry')),
        ];
    }

    /**
     * The request checked the cap before any work; it's checked again here, after the inserts and under the
     * user's row lock, because another paste may have landed in between (T9).
     *
     * @param  list<string>  $names
     */
    private function addNew(User $user, array $names): int
    {
        // A row lock where the database has one (MySQL, PostgreSQL); SQLite allows one writer anyway.
        $user->newQuery()->whereKey($user->id)->lockForUpdate()->first();

        $queuedAt = CarbonImmutable::now();
        $added = array_values(array_filter(
            array_map(fn(string $name): ?WatchedDomain => $this->insertUnlessListed($user, $name, $queuedAt), $names),
        ));

        $perUser = config()->integer('watchlist.limits.domains_per_user');
        $total = $user->watchedDomains()->count();

        if ($total > $perUser) {
            throw ValidationException::withMessages([
                'paste' => self::listFullMessage($perUser, $total - count($added), count($added)),
            ]);
        }

        foreach ($added as $domain) {
            // Dispatched after the commit, so a worker never picks up a row that doesn't exist yet.
            $this->bus->dispatch((new CheckWatchedDomain($domain->id))->afterCommit());
        }

        return count($added);
    }

    private function insertUnlessListed(User $user, string $name, CarbonImmutable $queuedAt): ?WatchedDomain
    {
        $domain = $user->watchedDomains()->make(['name' => $name]);
        $domain->check_queued_at = $queuedAt;

        try {
            // A savepoint, so a duplicate doesn't abort the whole transaction on PostgreSQL.
            $this->database->transaction(fn(): bool => $domain->save());
        } catch (UniqueConstraintViolationException) {
            // Already on the list, possibly added by another request a moment ago.
            return null;
        }

        return $domain;
    }

    /**
     * @return list<array{entry: string, reason: string}>
     */
    private function invalidEntries(ParsedDomainList $list): array
    {
        $listed = array_slice($list->rejected, 0, config()->integer('watchlist.limits.invalid_entries_listed'));

        return array_map(
            fn(array $rejected): array => ['entry' => $rejected['entry'], 'reason' => $rejected['reason']->label()],
            $listed,
        );
    }
}
