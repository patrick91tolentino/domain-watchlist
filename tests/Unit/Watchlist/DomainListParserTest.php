<?php

declare(strict_types=1);

use App\Watchlist\DomainListParser;
use App\Watchlist\DomainName;
use App\Watchlist\NameRejection;
use App\Watchlist\ParsedDomainList;

function parsePaste(string $paste): ParsedDomainList
{
    return (new DomainListParser())->parse($paste, ['com', 'net', 'org']);
}

/** @return list<string> */
function parsedNames(ParsedDomainList $list): array
{
    return array_map(fn(DomainName $name): string => $name->name, $list->names);
}

it('splits on every separator', function (string $paste): void {
    $list = parsePaste($paste);

    expect(parsedNames($list))->toBe(['a.com', 'b.net'])
        ->and($list->rejected)->toBe([])
        ->and($list->entryCount)->toBe(2);
})->with([
    'a space' => ['a.com b.net'],
    'a comma' => ['a.com,b.net'],
    'a semicolon' => ['a.com;b.net'],
    'a new line' => ["a.com\nb.net"],
    'a Windows new line' => ["a.com\r\nb.net"],
    'a tab' => ["a.com\tb.net"],
    'a comma and a space' => ['a.com, b.net'],
    'a run of mixed separators' => [" ,;\n\t a.com ;\n, \r\n b.net ,;"],
]);

it('splits mixes of separators in one paste', function (): void {
    $list = parsePaste("newidea.com, acme-widgets.com\nmybakery.net oldsite.net;slowsite.org\tbrandnew.com");

    expect(parsedNames($list))->toBe(['newidea.com', 'acme-widgets.com', 'mybakery.net', 'oldsite.net', 'slowsite.org', 'brandnew.com'])
        ->and($list->entryCount)->toBe(6);
});

it('returns nothing for an empty paste', function (string $paste): void {
    $list = parsePaste($paste);

    expect($list->names)->toBe([])
        ->and($list->rejected)->toBe([])
        ->and($list->entryCount)->toBe(0);
})->with([
    'nothing' => [''],
    'only separators' => [" ,;\n\t\r\n "],
]);

it('collapses duplicates, ignoring case, but counts every entry', function (): void {
    $list = parsePaste('a.com A.COM b.net a.com shop..com shop..com');

    expect(parsedNames($list))->toBe(['a.com', 'b.net'])
        ->and($list->rejected)->toBe([['entry' => 'shop..com', 'reason' => NameRejection::EmptyLabel]])
        ->and($list->entryCount)->toBe(6);
});

it('keeps the valid names and lists each invalid entry as typed, with its reason', function (): void {
    $list = parsePaste('ok-e2e-test.com, www.foo.com shop..com; https://x.com bücher.com Missing-E2E-Test.ORG');

    expect(parsedNames($list))->toBe(['ok-e2e-test.com', 'missing-e2e-test.org'])
        ->and($list->rejected)->toBe([
            ['entry' => 'www.foo.com', 'reason' => NameRejection::Subdomain],
            ['entry' => 'shop..com', 'reason' => NameRejection::EmptyLabel],
            ['entry' => 'https://x.com', 'reason' => NameRejection::LooksLikeUrl],
            ['entry' => 'bücher.com', 'reason' => NameRejection::NotAscii],
        ])
        ->and($list->entryCount)->toBe(6);
});

it('treats markup as plain invalid entries', function (): void {
    $list = parsePaste('ok-e2e-test.com <img src=x onerror=window.__xss=1>.com');

    expect(parsedNames($list))->toBe(['ok-e2e-test.com'])
        ->and(array_column($list->rejected, 'entry'))->toBe(['<img', 'src=x', 'onerror=window.__xss=1>.com']);
});

it('splits only on ASCII separators, so look-alike spaces stay inside an entry (T8)', function (string $paste): void {
    $list = parsePaste($paste);

    expect($list->names)->toBe([])
        ->and($list->rejected)->toHaveCount(1)
        ->and($list->rejected[0]['reason'])->toBe(NameRejection::NotAscii);
})->with([
    'a zero-width space' => ["a.com\u{200B}b.net"],
    'a non-breaking space' => ["a.com\u{00A0}b.net"],
    'an ideographic space' => ["a.com\u{3000}b.net"],
]);

it('counts the entries of an oversized paste for the per-paste limit', function (): void {
    $list = parsePaste(implode("\n", array_map(fn(int $n): string => "domain{$n}.com", range(1, 51))));

    expect($list->entryCount)->toBe(51)
        ->and($list->names)->toHaveCount(51);
});
