<?php

declare(strict_types=1);

namespace App\Watchlist;

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;

/**
 * The rules under "Health" in A1, in their order. Resolve it from the container, which reads
 * the threshold from config; the class itself never reads config, so it stays pure.
 */
final class HealthClassifier
{
    private const array REDEMPTION_STATUSES = ['redemption period', 'pending delete'];

    public function __construct(
        #[Config('watchlist.expiring_soon_days')]
        private readonly int $expiringSoonDays,
    ) {}

    public function classify(DomainSnapshot $snapshot, CarbonImmutable $today): HealthReport
    {
        return match ($snapshot->outcome) {
            null => new HealthReport(DomainHealth::Pending, null, null, false),
            LookupOutcome::Failed => new HealthReport(DomainHealth::Unknown, null, $this->failureReason($snapshot), false),
            LookupOutcome::NotRegistered => new HealthReport(DomainHealth::NotRegistered, null, null, false),
            LookupOutcome::Registered => $this->registeredHealth($snapshot, $today),
        };
    }

    private function registeredHealth(DomainSnapshot $snapshot, CarbonImmutable $today): HealthReport
    {
        // The status wins over the date: .com and .net names are renewed by the registry at expiry,
        // so the date can be a year ahead while the name is being deleted. Days left would mislead.
        if (array_intersect(self::REDEMPTION_STATUSES, $snapshot->statuses) !== []) {
            return new HealthReport(DomainHealth::Expired, null, null, true);
        }

        if ($snapshot->expiresAt === null) {
            return new HealthReport(DomainHealth::Unknown, null, HealthReport::NO_EXPIRY_DATE, false);
        }

        // Carbon 3's diffInDays is a signed float: compare both dates at UTC midnight, then cast.
        $daysLeft = (int) $today->utc()->startOfDay()->diffInDays($snapshot->expiresAt->utc()->startOfDay());

        $health = match (true) {
            $daysLeft < 0 => DomainHealth::Expired,
            $daysLeft <= $this->expiringSoonDays => DomainHealth::ExpiringSoon,
            default => DomainHealth::Ok,
        };

        return new HealthReport($health, $daysLeft, null, false);
    }

    private function failureReason(DomainSnapshot $snapshot): ?string
    {
        if ($snapshot->failure === LookupFailure::RegistryError) {
            return str_replace('{code}', (string) $snapshot->httpStatus, $snapshot->failure->label());
        }

        return $snapshot->failure?->label();
    }
}
