<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AddDomainsToWatchlist;
use App\Http\Requests\AddDomainsRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class WatchlistController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('watchlist/index');
    }

    public function store(AddDomainsRequest $request, AddDomainsToWatchlist $addDomains): RedirectResponse
    {
        $summary = $addDomains->handle($request->owner(), $request->parsedList());

        return to_route('watchlist.index')->with('summary', $summary);
    }

    public function destroy(): RedirectResponse
    {
        return back();
    }
}
