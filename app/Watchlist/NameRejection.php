<?php

declare(strict_types=1);

namespace App\Watchlist;

enum NameRejection
{
    case Empty;
    case NotAscii;
    case LooksLikeUrl;
    case Subdomain;
    case EmptyLabel;
    case BadLabel;
    case TooLong;
    case NoExtension;
    case UnsupportedExtension;

    public function label(): string
    {
        return match ($this) {
            // What separators leave behind; ignored silently, so it has no message (A2).
            self::Empty => '',
            self::NotAscii => "Internationalised names aren't supported yet",
            self::LooksLikeUrl => 'Enter just the domain, like example.com',
            self::Subdomain => 'Enter the registered domain (example.com), not a subdomain',
            self::EmptyLabel => 'Has an empty part (two dots in a row)',
            self::BadLabel => 'Use only letters, digits and hyphens, with no hyphen at the start or end',
            self::TooLong => 'Too long: 63 characters per part, 253 in total',
            self::NoExtension => 'Add the extension, like .com',
            self::UnsupportedExtension => 'Only .com, .net and .org are supported',
        };
    }
}
