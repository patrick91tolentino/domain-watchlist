<?php

declare(strict_types=1);

namespace App\Rdap;

final readonly class LookupResult
{
    private function __construct(
        public LookupOutcome $outcome,
        public ?DomainRecord $record = null,
        public ?LookupFailure $failure = null,
        public ?int $httpStatus = null,
    ) {}

    public static function registered(DomainRecord $record): self
    {
        return new self(LookupOutcome::Registered, record: $record);
    }

    public static function notRegistered(): self
    {
        return new self(LookupOutcome::NotRegistered);
    }

    public static function failed(LookupFailure $failure, ?int $httpStatus = null): self
    {
        return new self(LookupOutcome::Failed, failure: $failure, httpStatus: $httpStatus);
    }
}
