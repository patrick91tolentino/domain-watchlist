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

/**
 * Adds a parsed paste to the user's list and queues a check per new row (A1, "Pasted lists").
 */
final readonly class AddDomainsToWatchlist
{
    public function __construct(
        private ConnectionInterface $database,
        private Dispatcher $bus,
    ) {}

    /**
     * @return array{added: int, alreadyListed: int, invalid: list<array{entry: string, reason: string}>, rejectedInput: string}
     */
    public function handle(User $user, ParsedDomainList $list): array
    {
        $names = array_map(fn(DomainName $name): string => $name->name, $list->names);
        $added = $this->database->transaction(fn(): int => $this->addNew($user, $names));

        return [
            'added' => $added,
            'alreadyListed' => count($names) - $added,
            'invalid' => $this->invalidEntries($list),
            'rejectedInput' => implode("\n", array_column($list->rejected, 'entry')),
        ];
    }

    /**
     * @param  list<string>  $names
     */
    private function addNew(User $user, array $names): int
    {
        $listed = $user->watchedDomains()->whereIn('name', $names)->get(['name'])
            ->map(fn(WatchedDomain $domain): string => $domain->name)
            ->all();
        $new = array_diff($names, $listed);
        $queuedAt = CarbonImmutable::now();

        foreach ($new as $name) {
            $domain = $user->watchedDomains()->make(['name' => $name]);
            $domain->check_queued_at = $queuedAt;
            $domain->save();

            // Dispatched after the commit, so a worker never picks up a row that doesn't exist yet.
            $this->bus->dispatch((new CheckWatchedDomain($domain->id))->afterCommit());
        }

        return count($new);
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
