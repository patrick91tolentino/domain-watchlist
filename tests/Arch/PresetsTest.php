<?php

declare(strict_types=1);

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use App\Rdap\UnexpectedRdapResponse;
use App\Watchlist\DomainHealth;
use App\Watchlist\NameRejection;

arch('php')->preset()->php();

arch('security')->preset()->security();

// The plan keeps each enum, and the parser's exception, beside the code it belongs to
// (A1, "Architecture"), not in App\Enums or App\Exceptions: the preset rules these classes break.
arch('laravel')->preset()->laravel()->ignoring([
    DomainHealth::class,
    LookupFailure::class,
    LookupOutcome::class,
    NameRejection::class,
    UnexpectedRdapResponse::class,
]);
