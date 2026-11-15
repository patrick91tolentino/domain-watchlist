<?php

declare(strict_types=1);

namespace App\Rdap;

enum LookupOutcome: string
{
    case Registered = 'registered';
    case NotRegistered = 'not_registered';
    case Failed = 'failed';
}
