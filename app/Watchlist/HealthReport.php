<?php

declare(strict_types=1);

namespace App\Watchlist;

final readonly class HealthReport
{
    public const string NO_EXPIRY_DATE = 'No expiry date published by the registry';

    /**
     * @param  ?string  $reason  a LookupFailure label, or why the date is missing
     */
    public function __construct(
        public DomainHealth $health,
        public ?int $daysLeft,
        public ?string $reason,
        public bool $inRedemption,
    ) {}
}
