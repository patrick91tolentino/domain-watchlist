<?php

declare(strict_types=1);

use App\Jobs\CheckWatchedDomain;
use App\Models\User;
use App\Models\WatchedDomain;
use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use App\Rdap\RdapClient;
use Carbon\CarbonImmutable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function jobFixture(string $file): string
{
    return (string) file_get_contents(__DIR__ . '/../../fixtures/rdap/' . $file);
}

function fakeGoogleRegistry(mixed $answer): void
{
    Http::fake([
        'https://data.iana.org/rdap/dns.json' => Http::response(jobFixture('iana-dns.json')),
        'https://rdap.verisign.com/com/v1/domain/google.com' => $answer,
    ]);
}

function runCheck(WatchedDomain $domain): WatchedDomain
{
    (new CheckWatchedDomain($domain->id))->handle(app(RdapClient::class));

    return $domain->refresh();
}

function googleRow(): WatchedDomain
{
    return WatchedDomain::factory()
        ->registered(CarbonImmutable::parse('2027-01-01 00:00:00'))
        ->queued()
        ->create(['name' => 'google.com', 'last_confirmed_at' => CarbonImmutable::parse('2026-11-01 10:00:00')]);
}

beforeEach(function (): void {
    $this->freezeSecond();
});

it('records a registered domain from the registry answer', function (): void {
    fakeGoogleRegistry(Http::response(jobFixture('verisign-com-registered.json')));

    $domain = runCheck(WatchedDomain::factory()->queued()->create(['name' => 'google.com']));

    expect($domain->last_outcome)->toBe(LookupOutcome::Registered)
        ->and($domain->expires_at?->toIso8601ZuluString())->toBe('2028-09-14T04:00:00Z')
        ->and($domain->registered_at?->toIso8601ZuluString())->toBe('1997-09-15T04:00:00Z')
        ->and($domain->registrar)->toBe('MarkMonitor Inc.')
        ->and($domain->statuses)->toHaveCount(6)
        ->and($domain->last_failure)->toBeNull()
        ->and($domain->last_http_status)->toBeNull()
        ->and($domain->last_checked_at?->equalTo(now()))->toBeTrue()
        ->and($domain->last_confirmed_at?->equalTo(now()))->toBeTrue()
        ->and($domain->check_queued_at)->toBeNull();
});

it('clears the record when the domain is no longer registered', function (): void {
    fakeGoogleRegistry(Http::response('', 404));

    $domain = runCheck(googleRow());

    expect($domain->last_outcome)->toBe(LookupOutcome::NotRegistered)
        ->and($domain->expires_at)->toBeNull()
        ->and($domain->registered_at)->toBeNull()
        ->and($domain->registrar)->toBeNull()
        ->and($domain->statuses)->toBe([])
        ->and($domain->last_confirmed_at?->equalTo(now()))->toBeTrue()
        ->and($domain->check_queued_at)->toBeNull();
});

it('keeps the last good data after a failed lookup, and the status code of a registry error', function (): void {
    fakeGoogleRegistry(Http::response('', 503));

    $domain = runCheck(googleRow());

    expect($domain->last_outcome)->toBe(LookupOutcome::Failed)
        ->and($domain->last_failure)->toBe(LookupFailure::RegistryError)
        ->and($domain->last_http_status)->toBe(503)
        ->and($domain->expires_at?->toDateString())->toBe('2027-01-01')
        ->and($domain->registrar)->toBe('Example Registrar, Inc.')
        ->and($domain->statuses)->toBe(['client transfer prohibited'])
        ->and($domain->last_confirmed_at?->toDateTimeString())->toBe('2026-11-01 10:00:00')
        ->and($domain->last_checked_at?->equalTo(now()))->toBeTrue()
        ->and($domain->check_queued_at)->toBeNull();
});

it('clears an earlier status code on any outcome but a registry error', function (mixed $answer, LookupOutcome $outcome): void {
    fakeGoogleRegistry($answer);
    $row = WatchedDomain::factory()->failed(LookupFailure::RegistryError, 500)->queued()->create(['name' => 'google.com']);

    $domain = runCheck($row);

    expect($domain->last_outcome)->toBe($outcome)
        ->and($domain->last_http_status)->toBeNull();
})->with([
    'rate limited' => [fn() => Http::response('', 429), LookupOutcome::Failed],
    'registered' => [fn() => Http::response(jobFixture('verisign-com-registered.json')), LookupOutcome::Registered],
    'not registered' => [fn() => Http::response('', 404), LookupOutcome::NotRegistered],
]);

it('exits quietly when the row was removed', function (): void {
    Http::fake();
    $domain = WatchedDomain::factory()->queued()->create(['name' => 'google.com']);
    $job = new CheckWatchedDomain($domain->id);
    $domain->delete();

    $job->handle(app(RdapClient::class));
    $job->failed(new RuntimeException('worker crashed'));

    Http::assertNothingSent();
    expect(User::query()->find($domain->user_id)?->watchedDomains()->count())->toBe(0);
});

it('records that the check did not finish when the job fails, keeping the last good data', function (): void {
    $row = WatchedDomain::factory()->registered(CarbonImmutable::parse('2027-01-01 00:00:00'))
        ->failed(LookupFailure::RegistryError, 500)->queued()->create(['name' => 'google.com']);

    (new CheckWatchedDomain($row->id))->failed(new RuntimeException('worker crashed'));
    $domain = $row->refresh();

    expect($domain->last_outcome)->toBe(LookupOutcome::Failed)
        ->and($domain->last_failure)->toBe(LookupFailure::CheckDidNotFinish)
        ->and($domain->last_http_status)->toBeNull()
        ->and($domain->expires_at?->toDateString())->toBe('2027-01-01')
        ->and($domain->check_queued_at)->toBeNull();
});

it('carries only the row id in its payload (T18)', function (): void {
    $domain = WatchedDomain::factory()->create(['name' => 'secret-launch.com']);
    $user = User::query()->findOrFail($domain->user_id);

    $payload = serialize(new CheckWatchedDomain($domain->id));
    $constructor = new ReflectionMethod(CheckWatchedDomain::class, '__construct');

    expect($payload)->toContain('watchedDomainId";i:' . $domain->id . ';')
        ->not->toContain('secret-launch')
        ->not->toContain($user->email)
        ->not->toContain('user_id')
        ->and(array_map(fn(ReflectionParameter $parameter): string => $parameter->getName(), $constructor->getParameters()))
        ->toBe(['watchedDomainId']);
});

it('is unique per row, so a second dispatch for the same row is dropped (T10)', function (): void {
    Queue::fake();
    $domain = WatchedDomain::factory()->create();

    expect((new CheckWatchedDomain($domain->id))->uniqueId())->toBe((string) $domain->id);

    CheckWatchedDomain::dispatch($domain->id);
    CheckWatchedDomain::dispatch($domain->id);
    CheckWatchedDomain::dispatch($domain->id + 1);

    Queue::assertPushed(CheckWatchedDomain::class, 2);
});

it('waits in the queue once the registry lookup limit is reached (T10)', function (): void {
    config(['watchlist.limits.lookups_per_minute' => 1]);
    fakeGoogleRegistry(Http::response(jobFixture('verisign-com-registered.json')));
    $first = WatchedDomain::factory()->queued()->create(['name' => 'google.com']);
    $second = WatchedDomain::factory()->queued()->create(['name' => 'google.com', 'user_id' => User::factory()]);

    $runThroughMiddleware = function (CheckWatchedDomain $job): void {
        expect($job->middleware())->toEqual([new RateLimited('rdap')]);
        $job->middleware()[0]->handle($job, fn(CheckWatchedDomain $job) => $job->handle(app(RdapClient::class)));
    };

    $firstJob = (new CheckWatchedDomain($first->id))->withFakeQueueInteractions();
    $secondJob = (new CheckWatchedDomain($second->id))->withFakeQueueInteractions();
    $runThroughMiddleware($firstJob);
    $runThroughMiddleware($secondJob);

    $firstJob->assertNotReleased();
    $secondJob->assertReleased();
    expect($first->refresh()->last_outcome)->toBe(LookupOutcome::Registered)
        ->and($second->refresh()->last_outcome)->toBeNull()
        ->and($second->check_queued_at)->not->toBeNull();
});

it('retries until a deadline from config instead of a number of tries, and fails on a crash or timeout (V9)', function (): void {
    $job = new CheckWatchedDomain(1);

    expect($job->retryUntil())->toEqual(now()->addMinutes(10))
        ->and(property_exists($job, 'tries'))->toBeFalse()
        ->and($job->timeout)->toBe(30)
        ->and($job->maxExceptions)->toBe(1)
        ->and($job->failOnTimeout)->toBeTrue();

    config(['watchlist.retry_until_minutes' => 3, 'watchlist.job_timeout_seconds' => 12]);

    expect((new CheckWatchedDomain(1))->retryUntil())->toEqual(now()->addMinutes(3))
        ->and((new CheckWatchedDomain(1))->timeout)->toBe(12);
});
