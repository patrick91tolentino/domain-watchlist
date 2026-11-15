<?php

declare(strict_types=1);

use App\Jobs\CheckWatchedDomain;
use App\Models\User;
use App\Models\WatchedDomain;
use App\Rdap\LookupOutcome;
use App\Watchlist\NameRejection;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    $this->user = User::factory()->create();
});

function listedNames(User $user): array
{
    return $user->watchedDomains()->orderBy('name')->pluck('name')->all();
}

it('adds the valid new names from a mixed paste, queues one check each and flashes the summary', function (): void {
    WatchedDomain::factory()->for($this->user)->create(['name' => 'github.com']);

    $this->actingAs($this->user)
        ->post(route('watchlist.store'), ['paste' => "Example.com, example.com shop..com\ngithub.com; laravel.com\thttp://x.com"])
        ->assertRedirect(route('watchlist.index'))
        ->assertSessionHas('summary', [
            'added' => 2,
            'alreadyListed' => 1,
            'invalid' => [
                ['entry' => 'shop..com', 'reason' => NameRejection::EmptyLabel->label()],
                ['entry' => 'http://x.com', 'reason' => NameRejection::LooksLikeUrl->label()],
            ],
            'rejectedInput' => "shop..com\nhttp://x.com",
        ]);

    expect(listedNames($this->user))->toBe(['example.com', 'github.com', 'laravel.com']);

    $new = $this->user->watchedDomains()->whereIn('name', ['example.com', 'laravel.com'])->get();
    expect($new->every(fn(WatchedDomain $domain): bool => $domain->check_queued_at !== null))->toBeTrue();

    Queue::assertPushed(CheckWatchedDomain::class, 2);
    foreach ($new as $domain) {
        Queue::assertPushed(
            CheckWatchedDomain::class,
            fn(CheckWatchedDomain $job): bool => $job->watchedDomainId === $domain->id && $job->afterCommit === true,
        );
    }
});

it('lists at most 10 invalid entries but puts every one back in the box', function (): void {
    $paste = implode(' ', array_map(fn(int $number): string => "bad{$number}.xyz", range(1, 12)));

    $this->actingAs($this->user)->post(route('watchlist.store'), ['paste' => $paste]);

    $summary = session('summary');
    expect($summary['invalid'])->toHaveCount(config()->integer('watchlist.limits.invalid_entries_listed'))
        ->and(explode("\n", $summary['rejectedInput']))->toHaveCount(12)
        ->and($summary['added'])->toBe(0);
});

it('adds nothing from a paste over 5,000 characters (T9)', function (): void {
    $paste = str_repeat('a', config()->integer('watchlist.limits.paste_characters') - 3) . '.com';

    $this->actingAs($this->user)
        ->post(route('watchlist.store'), ['paste' => $paste])
        ->assertSessionHasErrors(['paste' => "That's more than 5,000 characters. Paste fewer domains at a time."]);

    $this->actingAs($this->user)
        ->postJson(route('watchlist.store'), ['paste' => $paste])
        ->assertUnprocessable();

    expect(listedNames($this->user))->toBe([]);
    Queue::assertNothingPushed();
});

it('adds nothing from a paste of 51 entries (T9)', function (): void {
    $perPaste = config()->integer('watchlist.limits.domains_per_paste');
    $paste = implode(',', array_map(fn(int $number): string => "site{$number}.com", range(1, $perPaste + 1)));

    $this->actingAs($this->user)
        ->post(route('watchlist.store'), ['paste' => $paste])
        ->assertSessionHasErrors(['paste' => 'Paste up to 50 domains at a time (you pasted 51).']);

    expect(listedNames($this->user))->toBe([]);
    Queue::assertNothingPushed();
});

it('adds nothing when the list would go over 200 domains (T9)', function (): void {
    $perUser = config()->integer('watchlist.limits.domains_per_user');
    WatchedDomain::factory()->for($this->user)->count($perUser - 1)->create();
    WatchedDomain::factory()->for($this->user)->create(['name' => 'github.com']);

    $this->actingAs($this->user)
        ->post(route('watchlist.store'), ['paste' => 'github.com new-one.com'])
        ->assertSessionHasErrors(['paste' => 'This would take your list over 200 domains (you have 200, and 1 is new).']);

    expect($this->user->watchedDomains()->count())->toBe($perUser);
    Queue::assertNothingPushed();
});

it('still adds names that take the list to exactly 200', function (): void {
    WatchedDomain::factory()->for($this->user)->count(config()->integer('watchlist.limits.domains_per_user') - 1)->create();

    $this->actingAs($this->user)
        ->post(route('watchlist.store'), ['paste' => 'last-one.com'])
        ->assertSessionHasNoErrors();

    expect($this->user->watchedDomains()->count())->toBe(200);
});

it('ignores user_id and result fields in the payload (T2)', function (): void {
    $other = User::factory()->create();

    $this->actingAs($this->user)->post(route('watchlist.store'), [
        'paste' => 'example.com',
        'user_id' => $other->id,
        'name' => 'smuggled.com',
        'expires_at' => '2099-01-01',
        'last_outcome' => LookupOutcome::Registered->value,
        'last_confirmed_at' => '2099-01-01',
        'registrar' => 'Smuggled',
    ])->assertSessionHasNoErrors();

    $domain = $this->user->watchedDomains()->sole();
    expect($domain->name)->toBe('example.com')
        ->and($domain->expires_at)->toBeNull()
        ->and($domain->last_outcome)->toBeNull()
        ->and($domain->last_confirmed_at)->toBeNull()
        ->and($domain->registrar)->toBeNull()
        ->and($other->watchedDomains()->count())->toBe(0);
});

it('rejects a paste that is missing or not a string', function (mixed $paste): void {
    $this->actingAs($this->user)
        ->post(route('watchlist.store'), ['paste' => $paste])
        ->assertSessionHasErrors('paste');

    Queue::assertNothingPushed();
})->with([[''], [['example.com']]]);

it('sends guests to the login page', function (): void {
    $this->post(route('watchlist.store'), ['paste' => 'example.com'])->assertRedirect(route('login'));

    Queue::assertNothingPushed();
});

function parsedPaste(string $paste): App\Watchlist\ParsedDomainList
{
    return (new App\Watchlist\DomainListParser())->parse($paste, ['com', 'net', 'org']);
}

it('re-checks the 200 cap inside the insert, for a paste that raced another (T9)', function (): void {
    $perUser = config()->integer('watchlist.limits.domains_per_user');
    WatchedDomain::factory()->for($this->user)->count($perUser - 1)->create();

    expect(fn() => app(App\Actions\AddDomainsToWatchlist::class)->handle($this->user, parsedPaste('one.com two.com')))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'This would take your list over 200 domains (you have 199, and 2 are new).');

    expect($this->user->watchedDomains()->count())->toBe($perUser - 1);
    Queue::assertNothingPushed();
});

it('counts a name that hits the unique index as already on the list, not a 500', function (): void {
    WatchedDomain::factory()->for($this->user)->create(['name' => 'example.com']);

    $summary = app(App\Actions\AddDomainsToWatchlist::class)->handle($this->user, parsedPaste('example.com new.com'));

    expect($summary['added'])->toBe(1)
        ->and($summary['alreadyListed'])->toBe(1)
        ->and(listedNames($this->user))->toBe(['example.com', 'new.com']);
    Queue::assertPushed(CheckWatchedDomain::class, 1);
});
