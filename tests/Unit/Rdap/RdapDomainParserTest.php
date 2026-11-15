<?php

declare(strict_types=1);

use App\Rdap\DomainRecord;
use App\Rdap\RdapDomainParser;
use App\Rdap\UnexpectedRdapResponse;
use App\Watchlist\DomainName;

/** @return array<mixed> */
function parserFixture(string $file): array
{
    $decoded = json_decode((string) file_get_contents(__DIR__ . '/../../fixtures/rdap/' . $file), true, flags: JSON_THROW_ON_ERROR);

    return is_array($decoded) ? $decoded : [];
}

function parseFixture(string $file, string $requested): DomainRecord
{
    $name = DomainName::tryFromInput($requested, ['com', 'net', 'org']);
    assert($name instanceof DomainName);

    return (new RdapDomainParser())->parse(parserFixture($file), $name);
}

it('parses the real Verisign answer, upper-case name and all', function (): void {
    $record = parseFixture('verisign-com-registered.json', 'google.com');

    expect($record->name)->toBe('google.com')
        ->and($record->registeredAt?->toIso8601ZuluString())->toBe('1997-09-15T04:00:00Z')
        ->and($record->expiresAt?->toIso8601ZuluString())->toBe('2028-09-14T04:00:00Z')
        ->and($record->statuses)->toBe([
            'client delete prohibited',
            'client transfer prohibited',
            'client update prohibited',
            'server delete prohibited',
            'server transfer prohibited',
            'server update prohibited',
        ])
        ->and($record->registrar)->toBe('MarkMonitor Inc.');
});

it('parses the real PIR answer, with its fractional seconds (V4)', function (): void {
    $record = parseFixture('pir-org-registered.json', 'wikipedia.org');

    expect($record->name)->toBe('wikipedia.org')
        ->and($record->registeredAt?->toIso8601ZuluString())->toBe('2001-01-13T00:12:14Z')
        ->and($record->expiresAt?->toIso8601ZuluString())->toBe('2027-01-13T00:12:14Z')
        ->and($record->statuses)->toBe(['client delete prohibited', 'client transfer prohibited', 'client update prohibited'])
        ->and($record->registrar)->toBe('MarkMonitor Inc.');
});

it('refuses an answer it must not trust (T11)', function (string $file, string $requested): void {
    parseFixture($file, $requested);
})->throws(UnexpectedRdapResponse::class)->with([
    'an answer for another name' => ['edited/verisign-com-wrong-name.json', 'google.com'],
    'a real answer for the wrong request' => ['verisign-com-registered.json', 'example.com'],
    'not a domain object' => ['edited/verisign-com-not-a-domain.json', 'google.com'],
    'an impossible expiry date' => ['edited/verisign-com-unparsable-date.json', 'google.com'],
]);

/** @param  array<mixed>  $json */
function parseGoogle(array $json): DomainRecord
{
    $name = DomainName::tryFromInput('google.com', ['com']);
    assert($name instanceof DomainName);

    return (new RdapDomainParser())->parse($json, $name);
}

it('refuses a date that is present but not strict RFC 3339 (T11)', function (mixed $date): void {
    $json = parserFixture('verisign-com-registered.json');
    $json['events'][1]['eventDate'] = $date;

    parseGoogle($json);
})->throws(UnexpectedRdapResponse::class)->with([
    'no T' => '2028-09-14 04:00:00Z',
    'no offset' => '2028-09-14T04:00:00',
    'free text' => 'next year',
    'an hour past 23' => '2028-09-14T25:00:00Z',
    'a trailing new line' => "2028-09-14T04:00:00Z\n",
    'a number' => 1_852_000_000,
]);

it('keeps a missing expiry date as null when the event is absent', function (): void {
    $record = parseFixture('edited/verisign-com-no-expiration.json', 'google.com');

    expect($record->expiresAt)->toBeNull()
        ->and($record->registeredAt?->toIso8601ZuluString())->toBe('1997-09-15T04:00:00Z');
});

it('keeps a missing expiry date as null when the event has no date', function (): void {
    $json = parserFixture('verisign-com-registered.json');
    unset($json['events'][1]['eventDate']);

    $record = parseGoogle($json);

    expect($json['events'][1]['eventAction'])->toBe('expiration')
        ->and($record->expiresAt)->toBeNull();
});

it('lowercases statuses with ASCII rules before filtering them (T8, T11)', function (): void {
    $json = parserFixture('verisign-com-registered.json');
    // U+212A, the Kelvin sign: mb_strtolower would turn it into "k" and let "keep" through.
    $json['status'] = ['CLIENT HOLD', "\u{212A}eep"];

    expect(parseGoogle($json)->statuses)->toBe(['client hold']);
});

it('keeps only lower-case statuses of letters and spaces, at most 20 (T11)', function (): void {
    $record = parseFixture('edited/verisign-com-junk-statuses.json', 'google.com');

    $expected = ['client hold'];
    foreach (range('a', 's') as $letter) {
        $expected[] = "status {$letter}";
    }

    expect($record->statuses)->toBe($expected);
});

it('strips control and format characters, U+202E included, from the registrar name and keeps the rest as plain text (T4, T11)', function (): void {
    $record = parseFixture('edited/pir-org-hostile-registrar.json', 'wikipedia.org');

    expect($record->registrar)->toBe('<script>alert(1)</script>Evil[2J Registrarmoc.elpmaxe')
        ->and($record->registrar)->not->toContain("\u{202E}")
        ->and($record->registrar)->not->toContain("\u{200B}");
});

it('caps the registrar name at 120 characters (T11)', function (): void {
    $record = parseFixture('edited/pir-org-long-registrar.json', 'wikipedia.org');

    expect($record->registrar)->toBe('Long Registrar ' . str_repeat('x', 105))
        ->and(mb_strlen((string) $record->registrar))->toBe(120);
});
