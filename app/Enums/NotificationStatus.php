<?php

namespace App\Enums;

enum NotificationStatus: string
{
    case QUEUED = 'queued';
    case SENT = 'sent';
    case DELIVERED = 'delivered';
    case DROPPED = 'dropped';

    public function label(): string
    {
        return match ($this) {
            self::QUEUED => 'In Queue',
            self::SENT => 'Sent',
            self::DELIVERED => 'Delivered',
            self::DROPPED => 'Dropped',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::DELIVERED, self::DROPPED], true);
    }
}
