<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\WatchedDomain;
use Illuminate\Support\Facades\Log;

it('removes the selected rows of your own list and flashes the count', function (): void {
    $user = User::factory()->create();
    [$first, $second, $kept] = WatchedDomain::factory()->for($user)->count(3)->create()->all();
    Log::spy();

    $this->actingAs($user)
        ->delete(route('watchlist.destroy'), ['ids' => [$first->id, $second->id]])
        ->assertRedirect(route('watchlist.index'))
        ->assertSessionHas('removed', 2);

    expect($user->watchedDomains()->pluck('id')->all())->toBe([$kept->id]);
    Log::shouldHaveReceived('info')
        ->once()
        ->with('Removed watched domains', ['user_id' => $user->id, 'action' => 'remove', 'count' => 2]);
});

it("removes nothing when user B sends user A's ids (T1)", function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $rowsOfA = WatchedDomain::factory()->for($userA)->count(2)->create();
    $rowOfB = WatchedDomain::factory()->for($userB)->create();

    $this->actingAs($userB)
        ->delete(route('watchlist.destroy'), ['ids' => $rowsOfA->pluck('id')->all()])
        ->assertRedirect(route('watchlist.index'))
        ->assertSessionHas('removed', 0);

    expect($userA->watchedDomains()->pluck('id')->all())->toBe($rowsOfA->pluck('id')->all())
        ->and($userB->watchedDomains()->pluck('id')->all())->toBe([$rowOfB->id]);
});

it('rejects invalid ids with a 422 (T9)', function (mixed $ids): void {
    $user = User::factory()->create();
    $row = WatchedDomain::factory()->for($user)->create();

    $response = $this->actingAs($user)
        ->deleteJson(route('watchlist.destroy'), ['ids' => $ids])
        ->assertUnprocessable();

    expect(array_keys($response->json('errors')))->each->toStartWith('ids');
    expect($user->watchedDomains()->pluck('id')->all())->toBe([$row->id]);
})->with([
    'missing' => [null],
    'empty' => [[]],
    'not a list' => ['1,2'],
    'not integers' => [['abc']],
    'duplicates' => [[1, 1]],
    'over 200' => [range(1, 201)],
]);

it('accepts exactly 200 ids', function (): void {
    $user = User::factory()->create();
    $max = config()->integer('watchlist.limits.selected_ids');

    $this->actingAs($user)
        ->deleteJson(route('watchlist.destroy'), ['ids' => range(1, $max)])
        ->assertRedirect(route('watchlist.index'));
});

it('sends guests to the login page', function (): void {
    $row = WatchedDomain::factory()->create();

    $this->delete(route('watchlist.destroy'), ['ids' => [$row->id]])->assertRedirect(route('login'));

    expect($row->fresh())->not->toBeNull();
});
