<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class WatchlistController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('watchlist/index');
    }

    public function store(): RedirectResponse
    {
        return back();
    }

    public function destroy(): RedirectResponse
    {
        return back();
    }
}
