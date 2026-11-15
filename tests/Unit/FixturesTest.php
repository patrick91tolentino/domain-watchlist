<?php

declare(strict_types=1);

const RDAP_FIXTURES = __DIR__ . '/../fixtures/rdap';

/** @return array<mixed> */
function rdapFixture(string $file): array
{
    $decoded = json_decode((string) file_get_contents(RDAP_FIXTURES . '/' . $file), true, flags: JSON_THROW_ON_ERROR);

    return is_array($decoded) ? $decoded : [];
}

// PIR writes fractional seconds of varying precision (".41Z", ".754Z"); Verisign writes none.
function parsesAsRfc3339(string $date): bool
{
    foreach (['Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s.uP'] as $format) {
        if (DateTimeImmutable::createFromFormat($format, $date) !== false) {
            return true;
        }
    }

    return false;
}

dataset('registered fixtures', [
    'google.com from Verisign' => ['verisign-com-registered.json', 'google.com'],
    'wikipedia.org from PIR' => ['pir-org-registered.json', 'wikipedia.org'],
]);

it('is a domain object for the requested name', function (string $file, string $name): void {
    $json = rdapFixture($file);

    expect($json['objectClassName'])->toBe('domain')
        ->and(strtolower($json['ldhName']))->toBe($name);
})->with('registered fixtures');

it('has an expiration event with a date that parses', function (string $file): void {
    $events = rdapFixture($file)['events'];
    $expiration = array_values(array_filter($events, fn(array $event): bool => $event['eventAction'] === 'expiration'));

    expect($expiration)->toHaveCount(1)
        ->and(parsesAsRfc3339($expiration[0]['eventDate']))->toBeTrue();
})->with('registered fixtures');

it('has a status list of strings', function (string $file): void {
    expect(rdapFixture($file)['status'])->toBeList()->not->toBeEmpty()->each->toBeString();
})->with('registered fixtures');

it('keeps the registry 404 body as it came: empty', function (): void {
    expect(file_get_contents(RDAP_FIXTURES . '/verisign-com-not-found.json'))->toBe('');
});

it('lists https RDAP servers for com, net and org in the IANA bootstrap file', function (string $extension): void {
    $services = rdapFixture('iana-dns.json')['services'];
    $matching = array_values(array_filter($services, fn(array $service): bool => in_array($extension, $service[0], true)));

    expect($matching)->toHaveCount(1)
        ->and($matching[0][1])->not->toBeEmpty()->each->toStartWith('https://');
})->with(['com', 'net', 'org']);

it('contains no email address outside example.com', function (): void {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../fixtures', FilesystemIterator::SKIP_DOTS));
    $found = [];

    foreach ($files as $file) {
        preg_match_all('/[A-Za-z0-9._%+-]+@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', (string) file_get_contents($file->getPathname()), $matches);
        foreach ($matches[1] as $domain) {
            if (strtolower($domain) !== 'example.com') {
                $found[] = $file->getFilename() . ': @' . $domain;
            }
        }
    }

    expect($found)->toBe([]);
});
