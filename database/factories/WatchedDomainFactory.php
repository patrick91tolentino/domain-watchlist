<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\WatchedDomain;
use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The default state is a domain that was never checked. The states set the columns as
 * the job would (the data model in a1-requirements.md).
 *
 * @extends Factory<WatchedDomain>
 */
class WatchedDomainFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->lexify('??????????') . '.com',
            'registrar' => null,
            'registered_at' => null,
            'expires_at' => null,
            'statuses' => [],
            'last_outcome' => null,
            'last_failure' => null,
            'last_http_status' => null,
            'check_queued_at' => null,
            'last_checked_at' => null,
            'last_confirmed_at' => null,
        ];
    }

    /**
     * A successful lookup. A null expiry date means the registry published none.
     */
    public function registered(?CarbonImmutable $expiresAt): static
    {
        return $this->state(fn(): array => [
            'registrar' => 'Example Registrar, Inc.',
            'registered_at' => CarbonImmutable::parse('2001-01-13 00:12:14'),
            'expires_at' => $expiresAt,
            'statuses' => ['client transfer prohibited'],
            'last_outcome' => LookupOutcome::Registered,
            'last_failure' => null,
            'last_http_status' => null,
            'last_checked_at' => CarbonImmutable::now(),
            'last_confirmed_at' => CarbonImmutable::now(),
        ]);
    }

    public function notRegistered(): static
    {
        return $this->state(fn(): array => [
            'registrar' => null,
            'registered_at' => null,
            'expires_at' => null,
            'statuses' => [],
            'last_outcome' => LookupOutcome::NotRegistered,
            'last_failure' => null,
            'last_http_status' => null,
            'last_checked_at' => CarbonImmutable::now(),
            'last_confirmed_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * Keeps whatever record data the other states set: a failure never clears it.
     */
    public function failed(LookupFailure $failure, ?int $httpStatus = null): static
    {
        return $this->state(fn(): array => [
            'last_outcome' => LookupOutcome::Failed,
            'last_failure' => $failure,
            'last_http_status' => $httpStatus,
            'last_checked_at' => CarbonImmutable::now(),
        ]);
    }

    public function queued(): static
    {
        return $this->state(fn(): array => [
            'check_queued_at' => CarbonImmutable::now(),
        ]);
    }
}
