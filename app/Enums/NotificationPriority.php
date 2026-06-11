<?php

namespace App\Enums;

enum NotificationPriority: string
{
    case TRANSACTIONAL = 'transactional';
    case MARKETING = 'marketing';

    public function label(): string
    {
        return match ($this) {
            self::TRANSACTIONAL => 'Transactional',
            self::MARKETING => 'Marketing',
        };
    }

    public function isHighPriority(): bool
    {
        return $this === self::TRANSACTIONAL;
    }

    public function queueName(): string
    {
        return match ($this) {
            self::TRANSACTIONAL => 'high_priority',
            self::MARKETING => 'default',
        };
    }
}
