<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckWatchedDomain implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public function __construct(public readonly int $watchedDomainId) {}

    public function uniqueId(): string
    {
        return (string) $this->watchedDomainId;
    }

    public function handle(): void {}
}
