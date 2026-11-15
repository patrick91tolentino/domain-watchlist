<?php

declare(strict_types=1);

namespace App\Watchlist;

/**
 * The rules under "Sorting" in A1: in redemption, then by expiry date, then the rows with no
 * date (Pending and Unknown), then Not registered; ties by name.
 */
final class ExpiryOrder
{
    private const int IN_REDEMPTION = 0;

    private const int DATED = 1;

    private const int UNDATED = 2;

    private const int NOT_REGISTERED = 3;

    /**
     * @param  list<WatchlistEntry>  $entries
     * @return list<WatchlistEntry>
     */
    public function sort(array $entries): array
    {
        usort($entries, fn(WatchlistEntry $left, WatchlistEntry $right): int => $this->key($left) <=> $this->key($right));

        return $entries;
    }

    /**
     * @return array{int, int, string}
     */
    private function key(WatchlistEntry $entry): array
    {
        $report = $entry->report;
        $expiresAt = $entry->snapshot->expiresAt;

        if ($report->inRedemption) {
            return [self::IN_REDEMPTION, 0, $entry->name];
        }

        if ($report->health === DomainHealth::NotRegistered) {
            return [self::NOT_REGISTERED, 0, $entry->name];
        }

        // An Unknown row may keep an earlier expiry date, but it has no days left, so it sorts as undated.
        // Keyed on the UTC date, the basis of days left, so rows showing the same date tie on name.
        if ($report->daysLeft !== null && $expiresAt !== null) {
            return [self::DATED, $expiresAt->utc()->startOfDay()->getTimestamp(), $entry->name];
        }

        return [self::UNDATED, 0, $entry->name];
    }
}
