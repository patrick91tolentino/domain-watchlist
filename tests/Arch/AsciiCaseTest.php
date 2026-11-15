<?php

declare(strict_types=1);

// T8: the multibyte case functions fold look-alikes into ASCII (the Kelvin sign into "k"). The ASCII check
// before lowercasing already refuses them in a pasted name; this keeps the second half of the control too.
arch('domain names, registry names and statuses are lowercased with ASCII rules only (T8)')
    ->expect(['App\Watchlist', 'App\Rdap'])
    ->not->toUse(['mb_strtolower', 'mb_strtoupper', 'mb_convert_case']);
