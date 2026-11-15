<?php

declare(strict_types=1);

namespace App\Rdap;

use Carbon\CarbonImmutable;

final readonly class DomainRecord
{
    /**
     * @param  list<string>  $statuses
     */
    public function __construct(
        public string $name,
        public ?CarbonImmutable $registeredAt,
        public ?CarbonImmutable $expiresAt,
        public array $statuses,
        public ?string $registrar,
    ) {}
}
