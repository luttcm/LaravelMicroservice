<?php

namespace App\Services\Providers;

interface NotificationProviderInterface
{
    /**
     * Send a notification through the provider.
     *
     * @param string $recipient
     * @param string $message
     * @return array{success: bool, error?: string}
     */
    public function send(string $recipient, string $message): array;

    /**
     * Get the provider name.
     */
    public function getName(): string;
}
