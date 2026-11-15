<?php

declare(strict_types=1);

namespace App\Watchlist;

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use Carbon\CarbonImmutable;

final readonly class DomainSnapshot
{
    /**
     * @param  ?LookupOutcome  $outcome  null when the domain was never checked
     * @param  ?int  $httpStatus  the registry's status code, kept with a RegistryError for its message
     * @param  list<string>  $statuses
     */
    public function __construct(
        public ?LookupOutcome $outcome,
        public ?LookupFailure $failure,
        public ?int $httpStatus,
        public ?CarbonImmutable $expiresAt,
        public array $statuses,
    ) {}
}
