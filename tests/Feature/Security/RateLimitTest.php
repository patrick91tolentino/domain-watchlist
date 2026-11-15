<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Queue;

function registrationPayload(int $number): array
{
    return [
        'name' => "Person {$number}",
        'email' => "person-{$number}@example.com",
        'password' => 'password',
        'password_confirmation' => 'password',
    ];
}

it('refuses the 6th failed login in a minute with a 429 (T12)', function (): void {
    $user = User::factory()->create();
    $attempt = fn() => $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

    foreach (range(1, 5) as $ignored) {
        $attempt()->assertSessionHasErrors('email');
    }

    $attempt()->assertTooManyRequests();
});

it('refuses the 4th registration from one address in an hour (T12)', function (): void {
    $allowed = config()->integer('watchlist.limits.registrations_per_hour');

    foreach (range(1, $allowed) as $number) {
        $this->post(route('register.store'), registrationPayload($number))->assertSessionHasNoErrors();
        auth()->logout();
    }

    $this->post(route('register.store'), registrationPayload($allowed + 1))
        ->assertSessionHasErrors(['email' => 'Too many accounts created from this address. Try again in 60 minutes.']);

    $this->assertGuest();
    expect(User::query()->count())->toBe($allowed);
});

it('sends the 11th watchlist write in a minute back to the page with the wait (T10)', function (): void {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $write = fn() => $this->withHeader('X-Inertia', 'true')->post(route('watchlist.store'), ['paste' => 'example.com']);

    foreach (range(1, config()->integer('watchlist.limits.writes_per_minute')) as $ignored) {
        $write()->assertRedirect();
    }

    $write()->assertRedirect(route('watchlist.index'))
        ->assertSessionHas('rateLimitedFor', 60);
});

it('keeps the 429 for a throttled write that is not an Inertia visit', function (): void {
    Queue::fake();
    $this->actingAs(User::factory()->create());

    foreach (range(1, config()->integer('watchlist.limits.writes_per_minute')) as $ignored) {
        $this->delete(route('watchlist.destroy'), ['ids' => [1]]);
    }

    $this->delete(route('watchlist.destroy'), ['ids' => [1]])->assertTooManyRequests();
});

it('refuses the 61st watchlist read in a minute with a 429 (T10)', function (): void {
    $this->actingAs(User::factory()->create());

    foreach (range(1, config()->integer('watchlist.limits.reads_per_minute')) as $ignored) {
        $this->get(route('watchlist.index'))->assertOk();
    }

    $this->get(route('watchlist.index'))->assertTooManyRequests();
});

it('says the registration wait in singular and plural minutes', function (int $secondsLater, string $wait): void {
    $allowed = config()->integer('watchlist.limits.registrations_per_hour');

    foreach (range(1, $allowed) as $number) {
        $this->post(route('register.store'), registrationPayload($number));
        auth()->logout();
    }

    $this->travel($secondsLater)->seconds();

    $this->post(route('register.store'), registrationPayload($allowed + 1))
        ->assertSessionHasErrors(['email' => "Too many accounts created from this address. Try again in {$wait}."]);
})->with([
    'one minute left' => [3570, '1 minute'],
    'two minutes left' => [3510, '2 minutes'],
]);
