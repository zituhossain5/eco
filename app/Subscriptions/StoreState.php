<?php

namespace App\Subscriptions;

enum StoreState: string
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Grace = 'grace';
    case Expired = 'expired';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Not started',
            self::Active => 'Active',
            self::Grace => 'Extra days',
            self::Expired => 'Expired',
            self::Suspended => 'Suspended',
        };
    }
}
