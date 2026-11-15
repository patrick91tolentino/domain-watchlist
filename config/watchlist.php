<?php

declare(strict_types=1);

return [

    /*
    | The extensions a watched domain may have. Each one needs a host in rdap_hosts.
    */

    'extensions' => ['com', 'net', 'org'],

    /*
    | Registry lookups. The bootstrap file says which RDAP server answers for an
    | extension; a URL from it is used only if it's https, has no user info or port,
    | and its host is listed here (checked against the live file: validation.md V1, V2).
    */

    'bootstrap_url' => 'https://data.iana.org/rdap/dns.json',
    'bootstrap_cache_hours' => 24,
    'rdap_hosts' => ['rdap.verisign.com', 'rdap.publicinterestregistry.org'],
    'allow_http' => false,
    'connect_timeout_seconds' => 3,
    'timeout_seconds' => 5,
    'max_response_bytes' => 256 * 1024,

    /*
    | End-to-end run only: point the lookups at the fake registry. Read only by
    | RdapBootstrap, and only outside production (T19).
    */

    'overrides' => [
        'bootstrap_url' => env('RDAP_BOOTSTRAP_URL'),
        'rdap_hosts' => array_values(array_filter(explode(',', (string) env('RDAP_HOSTS', '')))),
        'allow_http' => (bool) env('RDAP_ALLOW_HTTP', false),
    ],

    /*
    | Rate limits and sizes (the table in a1-requirements.md).
    */

    'limits' => [
        'writes_per_minute' => 10,
        'reads_per_minute' => 60,
        'registrations_per_hour' => 3,
        // The end-to-end run raises it: its registry is fake.
        'lookups_per_minute' => (int) env('WATCHLIST_LOOKUPS_PER_MINUTE', 20),
        'refresh_cooldown_minutes' => 5,
        'domains_per_paste' => 50,
        'domains_per_user' => 200,
        'paste_characters' => 5000,
        'selected_ids' => 200,
        'invalid_entries_listed' => 10,
    ],

    /*
    | Health and the queued check.
    */

    'expiring_soon_days' => 30,
    'retry_until_minutes' => 10,
    'job_timeout_seconds' => 30,

];
