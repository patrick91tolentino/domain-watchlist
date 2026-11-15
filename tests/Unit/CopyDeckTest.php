<?php

declare(strict_types=1);

use App\Rdap\LookupFailure;
use App\Watchlist\DomainHealth;
use App\Watchlist\HealthReport;
use App\Watchlist\NameRejection;

// The copy deck in A2 is the single source of every message, so the labels are compared
// with the document itself, not with a second copy typed into this test.
function copyDeck(): string
{
    return (string) file_get_contents(__DIR__ . '/../../docs/plan/a2-ux-ui-design.md');
}

/**
 * The table under a heading (its header row skipped, the separator never matches), as first
 * column without backticks => second column.
 *
 * @return array<string, string>
 */
function copyDeckTable(string $heading): array
{
    $section = explode($heading, copyDeck(), 2)[1] ?? '';
    $table = explode("\n\n", ltrim($section), 2)[0];
    preg_match_all('/^\| (.+?) \| (.+?) \|/m', $table, $rows, PREG_SET_ORDER);

    $labels = [];
    foreach (array_slice($rows, 1) as [, $first, $second]) {
        $labels[trim($first, '`')] = $second;
    }

    return $labels;
}

it('labels every lookup failure word for word from the copy deck', function (): void {
    $deck = copyDeckTable('**Lookup failures (`LookupFailure`):**');
    $labels = array_combine(
        array_map(fn(LookupFailure $failure): string => $failure->name, LookupFailure::cases()),
        array_map(fn(LookupFailure $failure): string => $failure->label(), LookupFailure::cases()),
    );

    expect($deck)->toHaveCount(7)
        ->and($labels)->toBe($deck);
});

it('labels every health word for word from the status badges', function (DomainHealth $health, string $badge): void {
    expect($health->label())->toBe(copyDeckTable('## Status badges')[$badge]);
})->with([
    [DomainHealth::Expired, 'Expired'],
    [DomainHealth::ExpiringSoon, 'Expiring soon'],
    [DomainHealth::Unknown, 'Unknown'],
    [DomainHealth::Pending, 'Pending or checking'],
    [DomainHealth::Ok, 'OK'],
    [DomainHealth::NotRegistered, 'Not registered'],
]);

it('covers every health case', function (): void {
    expect(DomainHealth::cases())->toHaveCount(6);
});

it('words the missing expiry date as the copy deck does', function (): void {
    expect(copyDeck())->toContain('"' . HealthReport::NO_EXPIRY_DATE . '"');
});

it('labels every name rejection word for word from the copy deck', function (): void {
    $deck = copyDeckTable('**Name rejections (`NameRejection`):**');
    $shown = array_values(array_filter(NameRejection::cases(), fn(NameRejection $rejection): bool => $rejection !== NameRejection::Empty));
    $labels = array_combine(
        array_map(fn(NameRejection $rejection): string => $rejection->name, $shown),
        array_map(fn(NameRejection $rejection): string => $rejection->label(), $shown),
    );

    expect($deck)->toHaveCount(8)
        ->and($labels)->toBe($deck);
});

it('gives empty entries no message, because the copy deck ignores them silently', function (): void {
    expect(NameRejection::Empty->label())->toBe('')
        ->and(copyDeck())->toContain('`Empty` entries are ignored silently');
});
