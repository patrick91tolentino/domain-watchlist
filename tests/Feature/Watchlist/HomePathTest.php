<?php

declare(strict_types=1);

use App\Models\User;

it('lands a user on the watchlist after logging in', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('watchlist.index', absolute: false));
});

it('sends the old dashboard address to the watchlist', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertRedirect('/watchlist');
});
