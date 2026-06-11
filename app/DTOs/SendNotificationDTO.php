<?php

namespace App\DTOs;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;

class SendNotificationDTO
{
    public function __construct(
        public readonly NotificationChannel $channel,
        public readonly array $recipients,
        public readonly string $message,
        public readonly NotificationPriority $priority,
        public readonly string $idempotencyKey,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            channel: NotificationChannel::from($data['channel']),
            recipients: $data['recipients'],
            message: $data['message'],
            priority: NotificationPriority::from($data['priority']),
            idempotencyKey: $data['idempotency_key'],
        );
    }
}
