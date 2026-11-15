<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Models\WatchedDomain;
use App\Watchlist\DomainSnapshot;
use App\Watchlist\ExpiryOrder;
use App\Watchlist\HealthClassifier;
use App\Watchlist\WatchlistEntry;
use Carbon\CarbonImmutable;

/**
 * Turns the user's rows into the page's `WatchlistRow` list (the UI contract in A1), most urgent first.
 *
 * @phpstan-type WatchlistRow array{
 *     id: int,
 *     name: string,
 *     expiresAt: ?string,
 *     daysLeft: ?int,
 *     health: string,
 *     reason: ?string,
 *     inRedemption: bool,
 *     checking: bool,
 *     lastConfirmedAt: ?string,
 * }
 */
final readonly class WatchlistPresenter
{
    public function __construct(
        private HealthClassifier $classifier,
        private ExpiryOrder $order,
    ) {}

    /**
     * @param  iterable<WatchedDomain>  $domains
     * @return list<WatchlistRow>
     */
    public function rows(iterable $domains, CarbonImmutable $today): array
    {
        $entries = [];

        foreach ($domains as $domain) {
            $entries[] = $this->entry($domain, $today);
        }

        return array_map($this->row(...), $this->order->sort($entries));
    }

    private function entry(WatchedDomain $domain, CarbonImmutable $today): WatchlistEntry
    {
        $snapshot = new DomainSnapshot(
            outcome: $domain->last_outcome,
            failure: $domain->last_failure,
            httpStatus: $domain->last_http_status,
            expiresAt: $domain->expires_at,
            statuses: $domain->statuses,
        );

        return new WatchlistEntry(
            id: $domain->id,
            name: $domain->name,
            snapshot: $snapshot,
            report: $this->classifier->classify($snapshot, $today),
            checking: $domain->check_queued_at !== null,
            lastConfirmedAt: $domain->last_confirmed_at,
        );
    }

    /**
     * @return WatchlistRow
     */
    private function row(WatchlistEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'name' => $entry->name,
            'expiresAt' => $entry->snapshot->expiresAt?->utc()->toIso8601ZuluString(),
            'daysLeft' => $entry->report->daysLeft,
            'health' => $entry->report->health->value,
            'reason' => $entry->report->reason,
            'inRedemption' => $entry->report->inRedemption,
            'checking' => $entry->checking,
            'lastConfirmedAt' => $entry->lastConfirmedAt?->utc()->toIso8601ZuluString(),
        ];
    }
}
