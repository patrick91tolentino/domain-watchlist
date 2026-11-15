<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\WatchedDomain;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

it('shows a user only their own rows (T1)', function (): void {
    $user = User::factory()->create();
    $mine = WatchedDomain::factory()->for($user)->create(['name' => 'mine.com']);
    WatchedDomain::factory()->for(User::factory())->create(['name' => 'theirs.com']);

    $this->actingAs($user)
        ->get(route('watchlist.index'))
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->component('watchlist/index')
            ->has('domains', 1)
            ->where('domains.0.id', $mine->id)
            ->where('domains.0.name', 'mine.com'));
});

it('gives every row each key of the contract with the right type', function (): void {
    $user = User::factory()->create();
    WatchedDomain::factory()->for($user)
        ->registered(CarbonImmutable::parse('2027-10-01 04:00:00', 'UTC'))
        ->create(['name' => 'example.com', 'check_queued_at' => CarbonImmutable::now()]);

    $this->actingAs($user)
        ->get(route('watchlist.index'))
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->has('domains.0', fn(AssertableInertia $row) => $row
                ->whereAllType([
                    'id' => 'integer',
                    'name' => 'string',
                    'expiresAt' => 'string|null',
                    'daysLeft' => 'integer|null',
                    'health' => 'string',
                    'reason' => 'string|null',
                    'inRedemption' => 'boolean',
                    'checking' => 'boolean',
                    'lastConfirmedAt' => 'string|null',
                ])
                ->where('expiresAt', '2027-10-01T04:00:00Z')
                ->where('health', fn(string $health): bool => in_array(
                    $health,
                    ['expired', 'expiring_soon', 'unknown', 'pending', 'ok', 'not_registered'],
                    true,
                ))
                ->where('lastConfirmedAt', fn(string $time): bool => str_ends_with($time, 'Z'))));
});

it('passes the flashed summary, removed count and wait, and the limits from the config', function (): void {
    $summary = ['added' => 1, 'alreadyListed' => 0, 'invalid' => [], 'rejectedInput' => ''];

    $this->actingAs(User::factory()->create())
        ->withSession(['summary' => $summary, 'removed' => 2, 'rateLimitedFor' => 42])
        ->get(route('watchlist.index'))
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->where('summary', $summary)
            ->where('removed', 2)
            ->where('rateLimitedFor', 42)
            ->where('limits', [
                'perPaste' => config()->integer('watchlist.limits.domains_per_paste'),
                'perUser' => config()->integer('watchlist.limits.domains_per_user'),
                'pasteCharacters' => config()->integer('watchlist.limits.paste_characters'),
            ]));
});

it('passes null flashes and an empty list to a new user', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('watchlist.index'))
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->where('domains', [])
            ->where('summary', null)
            ->where('removed', null)
            ->where('rateLimitedFor', null));
});

it('marks a row as checking exactly while its check is queued', function (): void {
    $user = User::factory()->create();
    WatchedDomain::factory()->for($user)->create(['name' => 'queued.com', 'check_queued_at' => CarbonImmutable::now()]);
    WatchedDomain::factory()->for($user)->notRegistered()->create(['name' => 'done.com']);

    $this->actingAs($user)
        ->get(route('watchlist.index'))
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->where('domains', fn($rows): bool => collect($rows)->pluck('checking', 'name')->sortKeys()->all()
                === ['done.com' => false, 'queued.com' => true]));
});

it('lets polling reload only the domains', function (): void {
    $user = User::factory()->create();
    WatchedDomain::factory()->for($user)->create();

    $this->actingAs($user)
        ->get(route('watchlist.index'))
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->reloadOnly('domains', fn(AssertableInertia $reload) => $reload
                ->has('domains', 1)
                ->missing('summary')
                ->missing('limits')));
});

it('runs the same number of queries for 1 row as for 200 (no N+1)', function (): void {
    $countQueries = function (int $rows): int {
        $user = User::factory()->create();
        WatchedDomain::factory()->for($user)->count($rows)->create();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get(route('watchlist.index'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($countQueries(200))->toBe($countQueries(1));
});

it('keeps a flash for the full page when a poll lands between the write and its redirect', function (string $flash, Closure $write): void {
    Illuminate\Support\Facades\Queue::fake();
    $user = User::factory()->create();
    $row = WatchedDomain::factory()->for($user)->create();
    $this->actingAs($user);
    $version = $this->get(route('watchlist.index'))->viewData('page')['version'];

    $write($this, $row);

    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'watchlist/index',
        'X-Inertia-Partial-Data' => 'domains',
    ])->get(route('watchlist.index'))->assertOk()->assertJsonMissingPath("props.{$flash}");
    $this->flushHeaders();

    $this->get(route('watchlist.index'))
        ->assertInertia(fn(AssertableInertia $page) => $page->whereNot($flash, null));
})->with([
    'the add summary' => ['summary', fn($test) => $test->post(route('watchlist.store'), ['paste' => 'example.com'])],
    'the removed count' => ['removed', fn($test, WatchedDomain $row) => $test->delete(route('watchlist.destroy'), ['ids' => [$row->id]])],
]);
