<?php

declare(strict_types=1);

// The helpers reach the container just as a facade does, so they're banned with them.
const IMPURE_DEPENDENCIES = [
    'Illuminate\Support\Facades',
    'Illuminate\Http',
    'Illuminate\Database',
    'app',
    'config',
    'cache',
    'request',
    'resolve',
    'now',
    'logger',
];

arch('the domain logic is pure: no facades, HTTP or database')
    ->expect('App\Watchlist')
    ->not->toUse(IMPURE_DEPENDENCIES);

arch('the RDAP parser is pure: no facades, HTTP or database')
    ->expect('App\Rdap\RdapDomainParser')
    ->not->toUse(IMPURE_DEPENDENCIES);

// D1: only the worker talks to registries, so a page request never waits on one.
arch('the web app never calls a registry')
    ->expect('App\Http')
    ->not->toUse([
        'App\Rdap\RdapClient',
        'App\Rdap\RdapBootstrap',
        'Illuminate\Support\Facades\Http',
        'Illuminate\Http\Client',
        'Http',
    ]);
