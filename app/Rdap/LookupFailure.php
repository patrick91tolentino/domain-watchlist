<?php

declare(strict_types=1);

namespace App\Rdap;

enum LookupFailure: string
{
    case UnexpectedResponse = 'unexpected_response';
    case ResponseTooLarge = 'response_too_large';
    case RateLimitedByRegistry = 'rate_limited_by_registry';
    case RegistryError = 'registry_error';
    case NoAnswer = 'no_answer';
    case NoRdapServer = 'no_rdap_server';
    case CheckDidNotFinish = 'check_did_not_finish';

    public function label(): string
    {
        return match ($this) {
            self::UnexpectedResponse => 'Unexpected answer from the registry',
            self::ResponseTooLarge => "The registry's answer was too large",
            self::RateLimitedByRegistry => 'Rate limited by the registry',
            self::RegistryError => 'The registry answered with an error (HTTP {code})',
            self::NoAnswer => 'No answer within 5 seconds',
            self::NoRdapServer => 'No registry lookup server found',
            self::CheckDidNotFinish => "The check didn't finish. Try again later.",
        };
    }
}
