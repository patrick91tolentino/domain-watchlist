<?php

declare(strict_types=1);

namespace App\Watchlist;

use Carbon\CarbonImmutable;

final class HealthClassifier
{
    public function classify(DomainSnapshot $snapshot, CarbonImmutable $today): HealthReport
    {
        return new HealthReport(DomainHealth::Pending, null, null, false);
    }
}
