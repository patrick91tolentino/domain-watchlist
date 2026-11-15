<?php

declare(strict_types=1);

namespace App\Rdap;

use App\Watchlist\DomainName;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * GET {base}domain/{name}, with each answer mapped to a LookupResult as in A1's "Lookup" table
 * (T6, T11, T13). Failure reasons are LookupFailure values, never exception text.
 */
final class RdapClient
{
    private const string USER_AGENT = 'domain-watchlist (+https://github.com/patrick91tolentino/domain-watchlist)';

    public function __construct(
        private readonly RdapBootstrap $bootstrap,
        private readonly RdapDomainParser $parser,
        private readonly Http $http,
        private readonly Config $config,
    ) {}

    public function lookup(DomainName $domain): LookupResult
    {
        $base = $this->bootstrap->baseUrlFor($domain->extension);
        if ($base === null) {
            return LookupResult::failed(LookupFailure::NoRdapServer);
        }

        try {
            $response = $this->http
                ->withOptions(['stream' => true])
                ->withHeaders(['Accept' => 'application/rdap+json', 'User-Agent' => self::USER_AGENT])
                ->connectTimeout($this->config->integer('watchlist.connect_timeout_seconds'))
                ->timeout($this->config->integer('watchlist.timeout_seconds'))
                ->withoutRedirecting()
                ->get($base . 'domain/' . rawurlencode($domain->name));
        } catch (ConnectionException|RequestException) {
            // A RequestException here is an error answer cut off mid-body: a transport failure, like a
            // dropped connection. Its message quotes the body, so it's never used (T13, T18).
            return LookupResult::failed(LookupFailure::NoAnswer);
        }

        return $this->resultFrom($response, $domain);
    }

    private function resultFrom(Response $response, DomainName $domain): LookupResult
    {
        $status = $response->status();

        return match (true) {
            $status === 404 => LookupResult::notRegistered(),
            $status === 429 => LookupResult::failed(LookupFailure::RateLimitedByRegistry),
            $status !== 200 => LookupResult::failed(LookupFailure::RegistryError, $status),
            default => $this->resultFromBody($response, $domain),
        };
    }

    private function resultFromBody(Response $response, DomainName $domain): LookupResult
    {
        $limit = $this->config->integer('watchlist.max_response_bytes');
        $declared = $response->header('Content-Length');
        if ($declared !== '' && (int) $declared > $limit) {
            return LookupResult::failed(LookupFailure::ResponseTooLarge);
        }

        // The body is streamed, so reading one byte past the cap refuses a larger answer without
        // ever holding it in memory (T11).
        $stream = $response->toPsrResponse()->getBody();
        try {
            $body = Utils::copyToString($stream, $limit + 1);
        } catch (RuntimeException) {
            return LookupResult::failed(LookupFailure::NoAnswer);
        } finally {
            $stream->close();
        }

        return strlen($body) > $limit
            ? LookupResult::failed(LookupFailure::ResponseTooLarge)
            : $this->parsed($body, $domain);
    }

    private function parsed(string $body, DomainName $domain): LookupResult
    {
        $json = json_decode($body, true);
        if (! is_array($json)) {
            return LookupResult::failed(LookupFailure::UnexpectedResponse);
        }

        try {
            return LookupResult::registered($this->parser->parse($json, $domain));
        } catch (UnexpectedRdapResponse) {
            return LookupResult::failed(LookupFailure::UnexpectedResponse);
        }
    }
}
