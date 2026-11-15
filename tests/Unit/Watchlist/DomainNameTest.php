<?php

declare(strict_types=1);

use App\Watchlist\DomainName;
use App\Watchlist\NameRejection;

const DOMAIN_NAME_TEST_EXTENSIONS = ['com', 'net', 'org'];

it('accepts a registered domain, trimmed and lowercased', function (string $input, string $name, string $extension): void {
    $result = DomainName::tryFromInput($input, DOMAIN_NAME_TEST_EXTENSIONS);

    expect($result)->toBeInstanceOf(DomainName::class)
        ->and($result->name)->toBe($name)
        ->and($result->extension)->toBe($extension);
})->with([
    'plain' => ['example.com', 'example.com', 'com'],
    'upper case' => ['EXAMPLE.ORG', 'example.org', 'org'],
    'surrounding whitespace' => ["  my-site.net\t", 'my-site.net', 'net'],
    'digits' => ['123.com', '123.com', 'com'],
    'one character' => ['a.org', 'a.org', 'org'],
    'inner double hyphen (punycode)' => ['xn--bcher-kva.com', 'xn--bcher-kva.com', 'com'],
    '63 characters' => [str_repeat('a', 63) . '.com', str_repeat('a', 63) . '.com', 'com'],
]);

it('rejects each rule with its reason', function (string $input, NameRejection $reason): void {
    expect(DomainName::tryFromInput($input, DOMAIN_NAME_TEST_EXTENSIONS))->toBe($reason);
})->with([
    'empty' => ['', NameRejection::Empty],
    'whitespace only' => [" \t\n", NameRejection::Empty],
    'not ASCII' => ['bücher.com', NameRejection::NotAscii],
    'a URL' => ['https://x.com', NameRejection::LooksLikeUrl],
    'a path' => ['example.com/about', NameRejection::LooksLikeUrl],
    'a port' => ['example.com:8080', NameRejection::LooksLikeUrl],
    'a subdomain' => ['www.foo.com', NameRejection::Subdomain],
    'two subdomains' => ['a.b.example.org', NameRejection::Subdomain],
    'two dots in a row' => ['shop..com', NameRejection::EmptyLabel],
    'a leading dot' => ['.com', NameRejection::EmptyLabel],
    'an underscore' => ['exa_mple.com', NameRejection::BadLabel],
    'a leading hyphen' => ['-example.com', NameRejection::BadLabel],
    'a trailing hyphen' => ['example-.com', NameRejection::BadLabel],
    'markup' => ['<img', NameRejection::BadLabel],
    'a 64-character part' => [str_repeat('a', 64) . '.com', NameRejection::TooLong],
    'a 300-character part' => [str_repeat('a', 300) . '.com', NameRejection::TooLong],
    'no extension' => ['example', NameRejection::NoExtension],
    'another extension' => ['example.io', NameRejection::UnsupportedExtension],
    'an extension that only looks right' => ['example.c0m', NameRejection::UnsupportedExtension],
]);

it('refuses everything that could change the lookup URL (T7)', function (string $input, NameRejection $reason): void {
    expect(DomainName::tryFromInput($input, DOMAIN_NAME_TEST_EXTENSIONS))->toBe($reason);
})->with([
    'parent directory' => ['../example.com', NameRejection::LooksLikeUrl],
    'parent directory after the name' => ['example.com/../admin', NameRejection::LooksLikeUrl],
    'query' => ['example.com?x=1', NameRejection::LooksLikeUrl],
    'fragment' => ['example.com#top', NameRejection::LooksLikeUrl],
    'encoded slash' => ['example.com%2fadmin', NameRejection::BadLabel],
    'encoded slash in front' => ['%2f%2e%2e.com', NameRejection::BadLabel],
    'user info' => ['admin@example.com', NameRejection::LooksLikeUrl],
    'a space inside' => ['exa mple.com', NameRejection::BadLabel],
    'a backslash' => ['example\\.com', NameRejection::BadLabel],
    'a trailing dot' => ['example.com.', NameRejection::EmptyLabel],
    'only dots' => ['..', NameRejection::EmptyLabel],
    'a control character' => ["exa\x01mple.com", NameRejection::BadLabel],
]);

it('refuses Unicode tricks before lowercasing (T8)', function (string $input): void {
    expect(DomainName::tryFromInput($input, DOMAIN_NAME_TEST_EXTENSIONS))->toBe(NameRejection::NotAscii);
})->with([
    'the Kelvin sign, which mb_strtolower turns into k' => ["\u{212A}ayak.com"],
    'a Cyrillic a' => ["\u{0430}pple.com"],
    'Cyrillic o twice' => ["g\u{043E}\u{043E}gle.com"],
    'a zero-width space' => ["exa\u{200B}mple.com"],
    'a zero-width joiner' => ["example\u{200D}.com"],
    'full-width letters' => ["\u{FF45}\u{FF58}\u{FF41}\u{FF4D}\u{FF50}\u{FF4C}\u{FF45}.com"],
    'a full-width dot' => ["example\u{FF0E}com"],
    'an ideographic full stop' => ["example\u{3002}com"],
    'a non-breaking space' => ["example.com\u{00A0}"],
    'a byte that is not UTF-8' => ["example\xFF.com"],
]);

it('lowercases ASCII only, so the Kelvin sign never becomes a k', function (): void {
    expect(DomainName::tryFromInput("\u{212A}.com", DOMAIN_NAME_TEST_EXTENSIONS))->toBe(NameRejection::NotAscii)
        ->and(DomainName::tryFromInput('K.com', DOMAIN_NAME_TEST_EXTENSIONS))->toBeInstanceOf(DomainName::class);
});

it('accepts only the extensions it is given', function (): void {
    expect(DomainName::tryFromInput('example.net', ['com']))->toBe(NameRejection::UnsupportedExtension);
});
