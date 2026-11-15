<?php

declare(strict_types=1);

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use App\Watchlist\DomainHealth;
use App\Watchlist\DomainSnapshot;
use App\Watchlist\HealthClassifier;
use App\Watchlist\HealthReport;
use Carbon\CarbonImmutable;
use Tests\TestCase;

// The app is booted only so one test can resolve the classifier with its threshold from config.
uses(TestCase::class);

const HEALTH_TODAY = '2026-11-15 13:00:00';

/**
 * @param  list<string>  $statuses
 */
function registeredSnapshot(?string $expiresAt, array $statuses = []): DomainSnapshot
{
    return new DomainSnapshot(
        LookupOutcome::Registered,
        null,
        null,
        $expiresAt === null ? null : CarbonImmutable::parse($expiresAt, 'UTC'),
        $statuses,
    );
}

function classifyOnHealthToday(DomainSnapshot $snapshot): HealthReport
{
    return (new HealthClassifier(30))->classify($snapshot, CarbonImmutable::parse(HEALTH_TODAY, 'UTC'));
}

it('classifies by whole UTC days left', function (string $expiresAt, DomainHealth $health, int $daysLeft): void {
    $report = classifyOnHealthToday(registeredSnapshot($expiresAt));

    expect($report->health)->toBe($health)
        ->and($report->daysLeft)->toBe($daysLeft)
        ->and($report->reason)->toBeNull()
        ->and($report->inRedemption)->toBeFalse();
})->with([
    '31 days left' => ['2026-12-16 04:00:00', DomainHealth::Ok, 31],
    '30 days left' => ['2026-12-15 23:59:59', DomainHealth::ExpiringSoon, 30],
    '0 days left, later today' => ['2026-11-15 23:00:00', DomainHealth::ExpiringSoon, 0],
    '0 days left, earlier today' => ['2026-11-15 04:00:00', DomainHealth::ExpiringSoon, 0],
    '1 day past' => ['2026-11-14 23:59:59', DomainHealth::Expired, -1],
    '12 days past' => ['2026-11-03 04:00:00', DomainHealth::Expired, -12],
]);

it('counts days in UTC whatever the timezone of today', function (): void {
    $today = CarbonImmutable::parse('2026-11-16 08:00:00', 'Pacific/Auckland');

    $report = (new HealthClassifier(30))->classify(registeredSnapshot('2026-11-16 04:00:00'), $today);

    expect($report->daysLeft)->toBe(1);
});

it('marks a domain in redemption or pending delete as expired, whatever its date', function (string $status): void {
    $report = classifyOnHealthToday(registeredSnapshot('2099-01-01 00:00:00', ['client transfer prohibited', $status]));

    expect($report)->toEqual(new HealthReport(DomainHealth::Expired, null, null, true));
})->with(['redemption period', 'pending delete']);

it('is unknown when the registry publishes no expiry date', function (): void {
    expect(classifyOnHealthToday(registeredSnapshot(null)))
        ->toEqual(new HealthReport(DomainHealth::Unknown, null, HealthReport::NO_EXPIRY_DATE, false));
});

it('is pending when the domain was never checked', function (): void {
    $snapshot = new DomainSnapshot(null, null, null, null, []);

    expect(classifyOnHealthToday($snapshot))->toEqual(new HealthReport(DomainHealth::Pending, null, null, false));
});

it('is not registered after a 404', function (): void {
    $snapshot = new DomainSnapshot(LookupOutcome::NotRegistered, null, null, null, []);

    expect(classifyOnHealthToday($snapshot))->toEqual(new HealthReport(DomainHealth::NotRegistered, null, null, false));
});

it('is unknown with the failure as the reason, even with earlier good data kept', function (LookupFailure $failure): void {
    $snapshot = new DomainSnapshot(LookupOutcome::Failed, $failure, null, CarbonImmutable::parse('2026-12-01', 'UTC'), ['pending delete']);

    expect(classifyOnHealthToday($snapshot))->toEqual(new HealthReport(DomainHealth::Unknown, null, $failure->label(), false));
})->with([
    LookupFailure::NoAnswer,
    LookupFailure::RateLimitedByRegistry,
    LookupFailure::UnexpectedResponse,
    LookupFailure::CheckDidNotFinish,
]);

it('puts the status code into a registry error reason', function (): void {
    $snapshot = new DomainSnapshot(LookupOutcome::Failed, LookupFailure::RegistryError, 302, null, []);

    expect(classifyOnHealthToday($snapshot)->reason)->toBe('The registry answered with an error (HTTP 302)');
});

it('takes the expiring-soon threshold from config when resolved from the container', function (): void {
    config(['watchlist.expiring_soon_days' => 7]);
    $today = CarbonImmutable::parse(HEALTH_TODAY, 'UTC');

    $classifier = app(HealthClassifier::class);

    expect($classifier->classify(registeredSnapshot('2026-11-22 00:00:00'), $today)->health)->toBe(DomainHealth::ExpiringSoon)
        ->and($classifier->classify(registeredSnapshot('2026-11-23 00:00:00'), $today)->health)->toBe(DomainHealth::Ok);
});
