<?php

declare(strict_types=1);

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use App\Watchlist\DomainSnapshot;
use App\Watchlist\ExpiryOrder;
use App\Watchlist\HealthClassifier;
use App\Watchlist\WatchlistEntry;
use Carbon\CarbonImmutable;

/**
 * @param  list<string>  $statuses
 */
function orderEntry(string $name, ?LookupOutcome $outcome, ?string $expiresAt = null, array $statuses = [], ?LookupFailure $failure = null): WatchlistEntry
{
    $snapshot = new DomainSnapshot($outcome, $failure, null, $expiresAt === null ? null : CarbonImmutable::parse($expiresAt, 'UTC'), $statuses);
    $report = (new HealthClassifier(30))->classify($snapshot, CarbonImmutable::parse('2026-11-15 13:00:00', 'UTC'));

    return new WatchlistEntry(crc32($name), $name, $snapshot, $report, false, null);
}

/**
 * @param  list<WatchlistEntry>  $entries
 * @return list<string>
 */
function sortedNames(array $entries): array
{
    return array_map(fn(WatchlistEntry $entry): string => $entry->name, (new ExpiryOrder())->sort($entries));
}

it('puts domains in redemption first, despite their far-off date', function (): void {
    $entries = [
        orderEntry('expired.com', LookupOutcome::Registered, '2026-10-01'),
        orderEntry('redeeming.net', LookupOutcome::Registered, '2099-01-01', ['redemption period']),
    ];

    expect(sortedNames($entries))->toBe(['redeeming.net', 'expired.com']);
});

it('orders dated domains by expiry, oldest first', function (): void {
    $entries = [
        orderEntry('later.com', LookupOutcome::Registered, '2028-01-01'),
        orderEntry('soon.com', LookupOutcome::Registered, '2026-11-30'),
        orderEntry('expired.com', LookupOutcome::Registered, '2026-10-01'),
    ];

    expect(sortedNames($entries))->toBe(['expired.com', 'soon.com', 'later.com']);
});

it('puts undated rows after dated ones, and not registered last', function (): void {
    $entries = [
        orderEntry('gone.com', LookupOutcome::NotRegistered),
        orderEntry('failed.com', LookupOutcome::Failed, '2026-11-20', failure: LookupFailure::NoAnswer),
        orderEntry('dated.com', LookupOutcome::Registered, '2030-01-01'),
        orderEntry('nodate.org', LookupOutcome::Registered),
        orderEntry('pending.com', null),
    ];

    expect(sortedNames($entries))->toBe(['dated.com', 'failed.com', 'nodate.org', 'pending.com', 'gone.com']);
});

it('breaks ties by name', function (): void {
    $entries = [
        orderEntry('b-same.com', LookupOutcome::Registered, '2027-05-05'),
        orderEntry('a-same.com', LookupOutcome::Registered, '2027-05-05'),
        orderEntry('z-gone.com', LookupOutcome::NotRegistered),
        orderEntry('y-gone.com', LookupOutcome::NotRegistered),
        orderEntry('d-redeem.com', LookupOutcome::Registered, '2099-01-01', ['pending delete']),
        orderEntry('c-redeem.com', LookupOutcome::Registered, '2027-01-01', ['redemption period']),
    ];

    expect(sortedNames($entries))->toBe(['c-redeem.com', 'd-redeem.com', 'a-same.com', 'b-same.com', 'y-gone.com', 'z-gone.com']);
});

it('treats expiries on the same UTC date as a tie, broken by name', function (): void {
    $entries = [
        orderEntry('a-late.com', LookupOutcome::Registered, '2027-05-05 23:00:00'),
        orderEntry('b-early.com', LookupOutcome::Registered, '2027-05-05 01:00:00'),
    ];

    expect(sortedNames($entries))->toBe(['a-late.com', 'b-early.com']);
});

it('returns an empty list unchanged', function (): void {
    expect((new ExpiryOrder())->sort([]))->toBe([]);
});
