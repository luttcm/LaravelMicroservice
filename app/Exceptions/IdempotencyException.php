<?php

namespace App\Exceptions;

use Exception;

class IdempotencyException extends Exception
{
    public function __construct(
        string $message,
        private readonly string $existingNotificationId,
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }

    public function getExistingNotificationId(): string
    {
        return $this->existingNotificationId;
    }
}
