<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WatchedDomain;
use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use App\Rdap\LookupResult;
use App\Rdap\RdapClient;
use App\Watchlist\DomainName;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Throwable;

/**
 * Looks up one watched domain and records the outcome (A1 "Background checks", A3 D4). It
 * carries only the row id (T18).
 */
class CheckWatchedDomain implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $timeout;

    // retryUntil overrides the worker's --tries=1, so without these a crash or a timeout would be
    // retried until the deadline instead of failing (validation.md V9). Releases still retry.
    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $watchedDomainId)
    {
        $this->timeout = config()->integer('watchlist.job_timeout_seconds');
    }

    public function uniqueId(): string
    {
        return (string) $this->watchedDomainId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('rdap')];
    }

    // Instead of $tries: each rate-limited release counts as an attempt.
    public function retryUntil(): DateTimeInterface
    {
        return CarbonImmutable::now()->addMinutes(config()->integer('watchlist.retry_until_minutes'));
    }

    public function handle(RdapClient $client): void
    {
        $domain = WatchedDomain::find($this->watchedDomainId);
        if ($domain === null) {
            return;
        }

        $extensions = array_values(array_filter(config()->array('watchlist.extensions'), is_string(...)));
        $name = DomainName::tryFromInput($domain->name, $extensions);

        // A stored name always passed this check; it can only fail if its extension left the config.
        $result = $name instanceof DomainName ? $client->lookup($name) : LookupResult::failed(LookupFailure::NoRdapServer);

        $domain->forceFill($this->changesFor($result) + ['check_queued_at' => null])->save();
    }

    public function failed(?Throwable $exception): void
    {
        WatchedDomain::find($this->watchedDomainId)?->forceFill(
            $this->failureChanges(LookupFailure::CheckDidNotFinish, null) + ['check_queued_at' => null],
        )->save();
    }

    /**
     * The columns each outcome changes, as the data model in A1 describes.
     *
     * @return array<string, mixed>
     */
    private function changesFor(LookupResult $result): array
    {
        if ($result->outcome === LookupOutcome::Failed) {
            return $this->failureChanges($result->failure ?? LookupFailure::UnexpectedResponse, $result->httpStatus);
        }

        $record = $result->record;
        $now = CarbonImmutable::now();

        return [
            'registrar' => $record?->registrar,
            'registered_at' => $record?->registeredAt,
            'expires_at' => $record?->expiresAt,
            'statuses' => $record === null ? [] : $record->statuses,
            'last_outcome' => $result->outcome,
            'last_failure' => null,
            'last_http_status' => null,
            'last_checked_at' => $now,
            'last_confirmed_at' => $now,
        ];
    }

    /**
     * Only these change on a failure, so the last good data stays.
     *
     * @return array<string, mixed>
     */
    private function failureChanges(LookupFailure $failure, ?int $httpStatus): array
    {
        return [
            'last_outcome' => LookupOutcome::Failed,
            'last_failure' => $failure,
            'last_http_status' => $failure === LookupFailure::RegistryError ? $httpStatus : null,
            'last_checked_at' => CarbonImmutable::now(),
        ];
    }
}
