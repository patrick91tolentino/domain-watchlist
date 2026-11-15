<?php

declare(strict_types=1);

use App\Rdap\RdapBootstrap;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const IANA_URL = 'https://data.iana.org/rdap/dns.json';

function ianaFixture(): string
{
    return (string) file_get_contents(__DIR__ . '/../../fixtures/rdap/iana-dns.json');
}

/**
 * @param  list<string>  $urls
 */
function bootstrapListing(array $urls): string
{
    return (string) json_encode(['version' => '1.0', 'services' => [[['com'], $urls]]]);
}

it('finds the RDAP base URL for each extension in the real IANA file', function (string $extension, string $url): void {
    Http::fake([IANA_URL => Http::response(ianaFixture())]);

    expect(app(RdapBootstrap::class)->baseUrlFor($extension))->toBe($url);
})->with([
    ['com', 'https://rdap.verisign.com/com/v1/'],
    ['net', 'https://rdap.verisign.com/net/v1/'],
    ['org', 'https://rdap.publicinterestregistry.org/rdap/'],
]);

it('caches the file, so a second lookup makes no request', function (): void {
    Http::fake([IANA_URL => Http::response(ianaFixture())]);
    $bootstrap = app(RdapBootstrap::class);

    $bootstrap->baseUrlFor('com');
    $bootstrap->baseUrlFor('org');

    Http::assertSentCount(1);
});

it('does not cache a failed load', function (): void {
    Http::fake([IANA_URL => Http::sequence()->push('', 500)->push(ianaFixture())]);
    $bootstrap = app(RdapBootstrap::class);

    expect($bootstrap->baseUrlFor('com'))->toBeNull()
        ->and($bootstrap->baseUrlFor('com'))->toBe('https://rdap.verisign.com/com/v1/');
    Http::assertSentCount(2);
});

it('treats a file of the wrong shape as unavailable, and does not cache it', function (string $body): void {
    Http::fake([IANA_URL => Http::response($body)]);
    $bootstrap = app(RdapBootstrap::class);

    expect($bootstrap->baseUrlFor('com'))->toBeNull()
        ->and($bootstrap->baseUrlFor('com'))->toBeNull();
    Http::assertSentCount(2);
})->with([
    'not JSON' => '{"services": [',
    'no services' => '{"version": "1.0"}',
    'services not a list' => '{"services": {"com": "https://rdap.verisign.com/com/v1/"}}',
    'a service without URLs' => '{"services": [[["com"]]]}',
    'URLs not a list' => '{"services": [[["com"], "https://rdap.verisign.com/com/v1/"]]}',
    'an extension not a string' => '{"services": [[[1], ["https://rdap.verisign.com/com/v1/"]]]}',
    'one bad service among good ones' => '{"services": [[["com"], ["https://rdap.verisign.com/com/v1/"]], "junk"]}',
]);

it('returns null for an extension the file does not list', function (): void {
    Http::fake([IANA_URL => Http::response(bootstrapListing(['https://rdap.verisign.com/com/v1/']))]);

    expect(app(RdapBootstrap::class)->baseUrlFor('net'))->toBeNull();
});

it('refuses a URL that is not https on an allow-listed host with no user or port (T6)', function (string $url): void {
    Http::fake([IANA_URL => Http::response(bootstrapListing([$url]))]);

    expect(app(RdapBootstrap::class)->baseUrlFor('com'))->toBeNull();
})->with([
    'plain http' => 'http://rdap.verisign.com/com/v1/',
    'user info' => 'https://user@rdap.verisign.com/com/v1/',
    'user and password' => 'https://user:secret@rdap.verisign.com/com/v1/',
    'a port' => 'https://rdap.verisign.com:8443/com/v1/',
    'an unlisted host' => 'https://rdap.example.net/com/v1/',
    'a listed host as a subdomain of another' => 'https://rdap.verisign.com.example.net/com/v1/',
    'the cloud metadata address' => 'http://169.254.169.254/',
    'not a URL' => 'rdap.verisign.com/com/v1/',
]);

it('takes the first URL that passes, and adds a missing trailing slash', function (): void {
    Http::fake([IANA_URL => Http::response(bootstrapListing([
        'http://169.254.169.254/',
        'https://RDAP.verisign.com/com/v1',
        'https://rdap.publicinterestregistry.org/rdap/',
    ]))]);

    expect(app(RdapBootstrap::class)->baseUrlFor('com'))->toBe('https://RDAP.verisign.com/com/v1/');
});

/**
 * @param  bool  $allowHttp  RDAP_ALLOW_HTTP
 */
function setRdapOverrides(bool $allowHttp): void
{
    config(['watchlist.overrides' => [
        'bootstrap_url' => 'http://127.0.0.1:8099/dns.json',
        'rdap_hosts' => ['127.0.0.1'],
        'allow_http' => $allowHttp,
    ]]);
}

it('uses the end-to-end overrides outside production', function (): void {
    setRdapOverrides(allowHttp: true);
    Http::fake(['http://127.0.0.1:8099/dns.json' => Http::response(bootstrapListing(['http://127.0.0.1:8099/rdap/']))]);

    expect(app(RdapBootstrap::class)->baseUrlFor('com'))->toBe('http://127.0.0.1:8099/rdap/');
});

it('still refuses plain http and a port outside production without RDAP_ALLOW_HTTP', function (): void {
    setRdapOverrides(allowHttp: false);
    Http::fake(['http://127.0.0.1:8099/dns.json' => Http::response(bootstrapListing(['http://127.0.0.1:8099/rdap/']))]);

    expect(app(RdapBootstrap::class)->baseUrlFor('com'))->toBeNull();
});

it('ignores every override in production: IANA, https and the allow-list still apply (T19)', function (): void {
    app()->detectEnvironment(fn(): string => 'production');
    setRdapOverrides(allowHttp: true);
    Http::fake([IANA_URL => Http::response(bootstrapListing([
        'http://127.0.0.1:8099/rdap/',
        'https://127.0.0.1/rdap/',
        'https://rdap.example.net/com/v1/',
    ]))]);

    expect(app(RdapBootstrap::class)->baseUrlFor('com'))->toBeNull();
    Http::assertSent(fn(Request $request): bool => $request->url() === IANA_URL);
    Http::assertSentCount(1);
});

it('refuses plain http and a port in production even on an allow-listed host, with RDAP_ALLOW_HTTP set (T19)', function (string $url): void {
    app()->detectEnvironment(fn(): string => 'production');
    setRdapOverrides(allowHttp: true);
    Http::fake([IANA_URL => Http::response(bootstrapListing([$url]))]);

    expect(app(RdapBootstrap::class)->baseUrlFor('com'))->toBeNull();
})->with([
    'plain http' => 'http://rdap.verisign.com/com/v1/',
    'a port' => 'https://rdap.verisign.com:8443/com/v1/',
]);
