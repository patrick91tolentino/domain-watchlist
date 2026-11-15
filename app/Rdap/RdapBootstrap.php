<?php

declare(strict_types=1);

namespace App\Rdap;

use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

/**
 * Extension -> RDAP base URL, from IANA's bootstrap file (T6, T19).
 */
final class RdapBootstrap
{
    private const array OVERRIDE_ENVIRONMENTS = ['local', 'testing', 'e2e'];

    public function __construct(
        private readonly Http $http,
        private readonly Cache $cache,
        private readonly Config $config,
        private readonly Application $app,
    ) {}

    /**
     * The first URL for the extension that passes the allow-list, or null when there is none.
     */
    public function baseUrlFor(string $extension): ?string
    {
        foreach ($this->services() ?? [] as [$extensions, $urls]) {
            if (in_array($extension, array_map(strtolower(...), $extensions), true)) {
                return $this->firstAllowedUrl($urls);
            }
        }

        return null;
    }

    /**
     * @return list<array{list<string>, list<string>}>|null
     */
    private function services(): ?array
    {
        $url = $this->setting('bootstrap_url');
        $key = 'rdap-bootstrap:' . $url;

        $cached = $this->validServices($this->cache->get($key));
        if ($cached !== null) {
            return $cached;
        }

        $services = $this->download($url);
        if ($services !== null) {
            $hours = $this->config->integer('watchlist.bootstrap_cache_hours');
            $this->cache->put($key, $services, CarbonImmutable::now()->addHours($hours));
        }

        return $services;
    }

    /**
     * @return list<array{list<string>, list<string>}>|null
     */
    private function download(string $url): ?array
    {
        try {
            $response = $this->http
                ->connectTimeout($this->config->integer('watchlist.connect_timeout_seconds'))
                ->timeout($this->config->integer('watchlist.timeout_seconds'))
                ->withoutRedirecting()
                ->get($url);
        } catch (ConnectionException) {
            return null;
        }

        $file = $response->status() === 200 ? json_decode($response->body(), true) : null;

        return is_array($file) ? $this->validServices($file['services'] ?? null) : null;
    }

    /**
     * A list of [extensions[], urls[]], all strings; anything else makes the whole file unusable.
     *
     * @return list<array{list<string>, list<string>}>|null
     */
    private function validServices(mixed $services): ?array
    {
        if (! is_array($services) || ! array_is_list($services)) {
            return null;
        }

        $valid = [];
        foreach ($services as $service) {
            if (! is_array($service) || ! self::isStringList($service[0] ?? null) || ! self::isStringList($service[1] ?? null)) {
                return null;
            }

            $valid[] = [$service[0], $service[1]];
        }

        return $valid;
    }

    /**
     * @phpstan-assert-if-true list<string> $value
     */
    private static function isStringList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value)
            && array_filter($value, is_string(...)) === $value;
    }

    /**
     * @param  list<string>  $urls
     */
    private function firstAllowedUrl(array $urls): ?string
    {
        foreach ($urls as $url) {
            if ($this->isAllowed($url)) {
                return rtrim($url, '/') . '/';
            }
        }

        return null;
    }

    private function isAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        // Plain http and a port are only for the fake registry in the end-to-end run.
        $scheme = $parts['scheme'] ?? '';
        $plainOrPort = $scheme === 'http' || isset($parts['port']);
        if (! in_array($scheme, ['https', 'http'], true) || ($plainOrPort && ! $this->allowsHttp())) {
            return false;
        }

        return in_array(strtolower($parts['host'] ?? ''), $this->hosts(), true);
    }

    private function overridesAllowed(): bool
    {
        // T19: the end-to-end variables never apply in production, whatever is set.
        return $this->app->environment(self::OVERRIDE_ENVIRONMENTS) === true;
    }

    private function setting(string $name): string
    {
        $override = $this->overridesAllowed() ? $this->config->get("watchlist.overrides.{$name}") : null;

        return is_string($override) && $override !== '' ? $override : $this->config->string("watchlist.{$name}");
    }

    /**
     * @return list<string>
     */
    private function hosts(): array
    {
        $override = $this->overridesAllowed() ? $this->config->array('watchlist.overrides.rdap_hosts') : [];
        $hosts = $override !== [] ? $override : $this->config->array('watchlist.rdap_hosts');

        return array_values(array_map(strtolower(...), array_filter($hosts, is_string(...))));
    }

    private function allowsHttp(): bool
    {
        return $this->config->boolean('watchlist.allow_http')
            || ($this->overridesAllowed() && $this->config->boolean('watchlist.overrides.allow_http'));
    }
}
