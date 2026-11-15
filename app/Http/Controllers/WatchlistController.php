<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AddDomainsToWatchlist;
use App\Http\Requests\AddDomainsRequest;
use App\Http\Requests\SelectedDomainsRequest;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Psr\Log\LoggerInterface;

class WatchlistController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('watchlist/index');
    }

    public function store(AddDomainsRequest $request, AddDomainsToWatchlist $addDomains): RedirectResponse
    {
        $summary = $addDomains->handle($this->owner($request), $request->parsedList());

        return to_route('watchlist.index')->with('summary', $summary);
    }

    public function destroy(SelectedDomainsRequest $request, LoggerInterface $log): RedirectResponse
    {
        $user = $this->owner($request);
        // Ids that belong to someone else simply match nothing (T1).
        $removed = $user->watchedDomains()->whereKey($request->ids())->delete();

        $log->info('Removed watched domains', ['user_id' => $user->id, 'action' => 'remove', 'count' => $removed]);

        return to_route('watchlist.index')->with('removed', $removed);
    }

    private function owner(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException();
        }

        return $user;
    }
}
