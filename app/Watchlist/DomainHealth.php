<?php

declare(strict_types=1);

namespace App\Watchlist;

enum DomainHealth: string
{
    case Expired = 'expired';
    case ExpiringSoon = 'expiring_soon';
    case Unknown = 'unknown';
    case Pending = 'pending';
    case Ok = 'ok';
    case NotRegistered = 'not_registered';

    public function label(): string
    {
        return match ($this) {
            self::Expired => 'Expired',
            self::ExpiringSoon => 'Expiring soon',
            self::Unknown => 'Unknown',
            self::Pending => 'Checking…',
            self::Ok => 'OK',
            self::NotRegistered => 'Not registered',
        };
    }
}
