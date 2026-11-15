<?php

declare(strict_types=1);

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use App\Rdap\LookupResult;
use App\Rdap\RdapClient;
use App\Watchlist\DomainName;
use GuzzleHttp\Exception\ResponseTransferException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const GOOGLE_LOOKUP_URL = 'https://rdap.verisign.com/com/v1/domain/google.com';

function clientFixture(string $file): string
{
    return (string) file_get_contents(__DIR__ . '/../../fixtures/rdap/' . $file);
}

function lookUpGoogle(): LookupResult
{
    $name = DomainName::tryFromInput('google.com', ['com']);
    assert($name instanceof DomainName);

    return app(RdapClient::class)->lookup($name);
}

/**
 * @param  mixed  $registryAnswer  a response, or a closure that builds one
 */
function fakeRegistry(mixed $registryAnswer): void
{
    Http::fake([
        'https://data.iana.org/rdap/dns.json' => Http::response(clientFixture('iana-dns.json')),
        GOOGLE_LOOKUP_URL => $registryAnswer,
    ]);
}

it('returns the parsed record for a 200 the parser accepts', function (): void {
    fakeRegistry(Http::response(clientFixture('verisign-com-registered.json'), 200, ['Content-Type' => 'application/rdap+json']));

    $result = lookUpGoogle();

    expect($result->outcome)->toBe(LookupOutcome::Registered)
        ->and($result->record?->name)->toBe('google.com')
        ->and($result->record?->expiresAt?->toIso8601ZuluString())->toBe('2028-09-14T04:00:00Z');
});

it('asks for RDAP JSON with a User-Agent naming the app and its repo', function (): void {
    fakeRegistry(Http::response(clientFixture('verisign-com-registered.json')));

    lookUpGoogle();

    Http::assertSent(fn(Request $request): bool => $request->url() === GOOGLE_LOOKUP_URL
        && $request->hasHeader('Accept', 'application/rdap+json')
        && str_contains($request->header('User-Agent')[0] ?? '', 'github.com/patrick91tolentino/domain-watchlist'));
});

it('reads a 404 with an empty body as not registered (V6)', function (): void {
    fakeRegistry(Http::response(clientFixture('verisign-com-not-found.json'), 404, ['Content-Type' => 'application/rdap+json']));

    expect(lookUpGoogle())->toEqual(LookupResult::notRegistered());
});

it('maps each failure to a fixed LookupFailure (T13)', function (mixed $answer, LookupFailure $failure, ?int $httpStatus): void {
    fakeRegistry($answer);

    expect(lookUpGoogle())->toEqual(LookupResult::failed($failure, $httpStatus));
})->with([
    '429' => [fn() => Http::response('', 429), LookupFailure::RateLimitedByRegistry, null],
    '500' => [fn() => Http::response('Internal error', 500), LookupFailure::RegistryError, 500],
    '503' => [fn() => Http::response('', 503), LookupFailure::RegistryError, 503],
    '204' => [fn() => Http::response('', 204), LookupFailure::RegistryError, 204],
    'a connection error' => [fn() => Http::failedConnection(), LookupFailure::NoAnswer, null],
    'invalid JSON' => [fn() => Http::response('{"objectClassName": "domain",'), LookupFailure::UnexpectedResponse, null],
    'JSON that is not an object' => [fn() => Http::response('"google.com"'), LookupFailure::UnexpectedResponse, null],
    'an answer for another name' => [fn() => Http::response(clientFixture('edited/verisign-com-wrong-name.json')), LookupFailure::UnexpectedResponse, null],
]);

it('records an error answer cut off mid-body as no answer, without throwing (T13)', function (int $status): void {
    fakeRegistry(fn(Request $request) => Create::rejectionFor(new ResponseTransferException(
        'Connection reset while reading the body',
        $request->toPsrRequest(),
        new Psr7Response($status, ['Content-Type' => 'application/rdap+json'], '{"errorCode": ' . $status),
    )));

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::NoAnswer));
})->with([500, 404]);

it('does not follow a redirect, and records it as a registry error (T6)', function (): void {
    fakeRegistry(Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']));

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::RegistryError, 302));
    Http::assertNotSent(fn(Request $request): bool => str_contains($request->url(), '169.254.169.254'));
});

it('refuses a body whose Content-Length is over the cap (T11)', function (): void {
    fakeRegistry(Http::response(clientFixture('verisign-com-registered.json'), 200, ['Content-Length' => (string) (256 * 1024 + 1)]));

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::ResponseTooLarge));
});

it('refuses a body over the cap even without a Content-Length (T11)', function (): void {
    $body = clientFixture('verisign-com-registered.json');
    fakeRegistry(Http::response($body . str_repeat(' ', 256 * 1024 + 1 - strlen($body))));

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::ResponseTooLarge));
});

it('stops reading a body with no Content-Length one byte past the cap (T11)', function (): void {
    $pulled = 0;
    $tenMegabytes = new PumpStream(function (int $length) use (&$pulled): string|false {
        $chunk = min($length, 10 * 1024 * 1024 - $pulled);
        $pulled += $chunk;

        return $chunk > 0 ? str_repeat(' ', $chunk) : false;
    });
    fakeRegistry(fn() => Create::promiseFor(new Psr7Response(200, [], $tenMegabytes)));

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::ResponseTooLarge))
        ->and($pulled)->toBe(256 * 1024 + 1);
});

it('records a 200 cut off mid-body as no answer (T13)', function (): void {
    $cutOff = new PumpStream(fn(): string => throw new RuntimeException('Connection reset by peer'));
    fakeRegistry(fn() => Create::promiseFor(new Psr7Response(200, [], $cutOff)));

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::NoAnswer));
});

it('accepts a body of exactly the cap', function (): void {
    $body = clientFixture('verisign-com-registered.json');
    fakeRegistry(Http::response($body . str_repeat(' ', 256 * 1024 - strlen($body))));

    expect(lookUpGoogle()->outcome)->toBe(LookupOutcome::Registered);
});

it('takes the cap from config', function (): void {
    config(['watchlist.max_response_bytes' => 1000]);
    fakeRegistry(Http::response(clientFixture('verisign-com-registered.json')));

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::ResponseTooLarge));
});

it('reports no RDAP server when the bootstrap is unavailable, without asking a registry', function (): void {
    Http::fake(['https://data.iana.org/rdap/dns.json' => Http::response('', 500)]);

    expect(lookUpGoogle())->toEqual(LookupResult::failed(LookupFailure::NoRdapServer));
    Http::assertSentCount(1);
});
