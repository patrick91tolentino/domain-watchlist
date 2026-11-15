<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\WatchedDomain;
use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;

it('lets only the name be mass-assigned (T2)', function (): void {
    expect((new WatchedDomain())->getFillable())->toBe(['name']);
});

it('creates a never-checked row through the user', function (): void {
    $user = User::factory()->create();

    $domain = $user->watchedDomains()->create(['name' => 'example.com'])->refresh();

    expect($domain->user_id)->toBe($user->id)
        ->and($domain->statuses)->toBe([])
        ->and($domain->last_outcome)->toBeNull()
        ->and($domain->check_queued_at)->toBeNull();
});

it('refuses result fields in a mass assignment (T2)', function (string $field, string|int $value): void {
    $user = User::factory()->create();

    $user->watchedDomains()->create(['name' => 'example.com', $field => $value]);
})->throws(MassAssignmentException::class)->with([
    ['last_outcome', 'registered'],
    ['last_http_status', 500],
]);

it('keeps one row per name for each user', function (): void {
    $user = User::factory()->create();
    $user->watchedDomains()->create(['name' => 'example.com']);

    $user->watchedDomains()->create(['name' => 'example.com']);
})->throws(QueryException::class);

it('removes the rows with their user', function (): void {
    $domain = WatchedDomain::factory()->create();

    $domain->user()->firstOrFail()->delete();

    expect(WatchedDomain::query()->count())->toBe(0);
});

it('stores a registered lookup as the job would', function (): void {
    $expiresAt = CarbonImmutable::parse('2099-01-01 00:00:00');

    $domain = WatchedDomain::factory()->registered($expiresAt)->create()->refresh();

    expect($domain->last_outcome)->toBe(LookupOutcome::Registered)
        ->and($domain->expires_at?->equalTo($expiresAt))->toBeTrue()
        ->and($domain->registered_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($domain->statuses)->toBe(['client transfer prohibited'])
        ->and($domain->last_confirmed_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('stores a registered lookup with no expiry date', function (): void {
    $domain = WatchedDomain::factory()->registered(null)->create()->refresh();

    expect($domain->last_outcome)->toBe(LookupOutcome::Registered)
        ->and($domain->expires_at)->toBeNull();
});

it('stores a not-registered lookup with no record data', function (): void {
    $domain = WatchedDomain::factory()->notRegistered()->create()->refresh();

    expect($domain->last_outcome)->toBe(LookupOutcome::NotRegistered)
        ->and($domain->expires_at)->toBeNull()
        ->and($domain->registrar)->toBeNull()
        ->and($domain->last_confirmed_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('stores a failed lookup and keeps the last good data', function (): void {
    $expiresAt = CarbonImmutable::parse('2099-01-01 00:00:00');

    $domain = WatchedDomain::factory()->registered($expiresAt)->failed(LookupFailure::NoAnswer)->create()->refresh();

    expect($domain->last_outcome)->toBe(LookupOutcome::Failed)
        ->and($domain->last_failure)->toBe(LookupFailure::NoAnswer)
        ->and($domain->expires_at?->equalTo($expiresAt))->toBeTrue()
        ->and($domain->last_confirmed_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('keeps the registry status code with a registry error, and clears it on success', function (): void {
    $failed = WatchedDomain::factory()->failed(LookupFailure::RegistryError, 503)->create()->refresh();
    $recovered = WatchedDomain::factory()->failed(LookupFailure::RegistryError, 503)->registered(null)->create()->refresh();

    expect($failed->last_failure)->toBe(LookupFailure::RegistryError)
        ->and($failed->last_http_status)->toBe(503)
        ->and($recovered->last_http_status)->toBeNull();
});

it('stores a queued check', function (): void {
    $domain = WatchedDomain::factory()->queued()->create()->refresh();

    expect($domain->check_queued_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($domain->last_outcome)->toBeNull();
});
