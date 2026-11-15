<?php

declare(strict_types=1);

arch('app code uses strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('database code uses strict types')
    ->expect('Database')
    ->toUseStrictTypes();
