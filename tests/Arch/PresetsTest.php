<?php

declare(strict_types=1);

use App\Rdap\LookupFailure;
use App\Rdap\LookupOutcome;
use App\Watchlist\DomainHealth;
use App\Watchlist\NameRejection;

arch('php')->preset()->php();

arch('security')->preset()->security();

// The plan keeps each enum beside the code it belongs to (A1, "Architecture"), not in
// App\Enums, which is the one preset rule these classes break.
arch('laravel')->preset()->laravel()->ignoring([
    DomainHealth::class,
    LookupFailure::class,
    LookupOutcome::class,
    NameRejection::class,
]);
