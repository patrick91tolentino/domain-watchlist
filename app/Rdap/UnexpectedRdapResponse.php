<?php

declare(strict_types=1);

namespace App\Rdap;

use RuntimeException;

/**
 * The registry answered 200 with something that isn't a usable domain record (T11).
 * Its message is for developers only; users see LookupFailure::UnexpectedResponse.
 */
final class UnexpectedRdapResponse extends RuntimeException {}
