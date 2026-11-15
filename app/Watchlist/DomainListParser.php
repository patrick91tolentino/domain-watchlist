<?php

declare(strict_types=1);

namespace App\Watchlist;

final class DomainListParser
{
    /**
     * @param  list<string>  $extensions
     */
    public function parse(string $paste, array $extensions): ParsedDomainList
    {
        $entries = preg_split('/[\s,;]+/', $paste, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $names = [];
        $rejected = [];

        foreach ($entries as $entry) {
            $result = DomainName::tryFromInput($entry, $extensions);

            if ($result instanceof DomainName) {
                $names[$result->name] ??= $result;
            } elseif ($result !== NameRejection::Empty) {
                $rejected[$entry] ??= ['entry' => $entry, 'reason' => $result];
            }
        }

        return new ParsedDomainList(array_values($names), array_values($rejected), count($entries));
    }
}
