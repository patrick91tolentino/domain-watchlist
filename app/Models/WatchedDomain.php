<?php

declare(strict_types=1);

namespace App\Models;

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use Carbon\CarbonImmutable;
use Database\Factories\WatchedDomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Query it through `$user->watchedDomains()`, never statically (T1); the job writes its
 * results with `forceFill()`, because only `name` is mass-assignable (T2).
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $registrar
 * @property CarbonImmutable|null $registered_at
 * @property CarbonImmutable|null $expires_at
 * @property list<string> $statuses
 * @property LookupOutcome|null $last_outcome
 * @property LookupFailure|null $last_failure
 * @property int|null $last_http_status
 * @property CarbonImmutable|null $check_queued_at
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $last_confirmed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class WatchedDomain extends Model
{
    /** @use HasFactory<WatchedDomainFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['name'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'statuses' => '[]',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registered_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'statuses' => 'array',
            'last_outcome' => LookupOutcome::class,
            'last_failure' => LookupFailure::class,
            'last_http_status' => 'integer',
            'check_queued_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
            'last_confirmed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
