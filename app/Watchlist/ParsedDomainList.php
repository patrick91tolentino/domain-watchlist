<?php

declare(strict_types=1);

namespace App\Watchlist;

final readonly class ParsedDomainList
{
    /**
     * @param  list<DomainName>  $names  valid and de-duplicated, in the order pasted
     * @param  list<array{entry: string, reason: NameRejection}>  $rejected  each invalid entry once, as typed
     * @param  int  $entryCount  every entry the separators produced, for the per-paste limit
     */
    public function __construct(
        public array $names,
        public array $rejected,
        public int $entryCount,
    ) {}
}
