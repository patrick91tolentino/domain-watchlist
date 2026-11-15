<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AddDomainsToWatchlist;
use App\Http\Presenters\WatchlistPresenter;
use App\Http\Requests\AddDomainsRequest;
use App\Http\Requests\SelectedDomainsRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Psr\Log\LoggerInterface;

class WatchlistController extends Controller
{
    private const array FLASHED = ['summary', 'removed', 'rateLimitedFor'];

    public function index(Request $request, WatchlistPresenter $presenter): Response
    {
        $user = $this->owner($request);
        $this->keepFlashesThroughPolls($request);

        return Inertia::render('watchlist/index', [
            'domains' => fn(): array => $presenter->rows($user->watchedDomains()->get(), CarbonImmutable::now('UTC')),
            'summary' => $request->session()->get('summary'),
            'removed' => $request->session()->get('removed'),
            'rateLimitedFor' => $request->session()->get('rateLimitedFor'),
            'limits' => [
                'perPaste' => config()->integer('watchlist.limits.domains_per_paste'),
                'perUser' => config()->integer('watchlist.limits.domains_per_user'),
                'pasteCharacters' => config()->integer('watchlist.limits.paste_characters'),
            ],
        ]);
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

    /**
     * A poll can land between a write and the redirect's full visit; it doesn't show the flashes, so it mustn't
     * use them up (A2 S2, S7, S8).
     */
    private function keepFlashesThroughPolls(Request $request): void
    {
        $partial = $request->header('X-Inertia-Partial-Data');

        if (! is_string($partial)) {
            return;
        }

        $requested = explode(',', $partial);
        $request->session()->keep(array_values(array_diff(self::FLASHED, $requested)));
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
