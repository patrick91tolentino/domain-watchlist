<?php

declare(strict_types=1);

namespace App\Watchlist;

final class ExpiryOrder
{
    /**
     * @param  list<WatchlistEntry>  $entries
     * @return list<WatchlistEntry>
     */
    public function sort(array $entries): array
    {
        return $entries;
    }
}
