<?php

declare(strict_types=1);

use App\Http\Controllers\WatchlistController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

Route::get('/', fn(): Response => Inertia::render('welcome'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/watchlist')->name('dashboard');

    Route::get('watchlist', [WatchlistController::class, 'index'])
        ->middleware('throttle:watchlist-reads')
        ->name('watchlist.index');
    Route::post('watchlist', [WatchlistController::class, 'store'])
        ->middleware('throttle:watchlist-writes')
        ->name('watchlist.store');
    Route::delete('watchlist', [WatchlistController::class, 'destroy'])
        ->middleware('throttle:watchlist-writes')
        ->name('watchlist.destroy');
});

require __DIR__ . '/settings.php';
