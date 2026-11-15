<?php

declare(strict_types=1);

namespace App\Watchlist;

use Carbon\CarbonImmutable;

final readonly class WatchlistEntry
{
    public function __construct(
        public int $id,
        public string $name,
        public DomainSnapshot $snapshot,
        public HealthReport $report,
        public bool $checking,
        public ?CarbonImmutable $lastConfirmedAt,
    ) {}
}
