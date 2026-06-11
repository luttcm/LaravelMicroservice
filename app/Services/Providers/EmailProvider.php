<?php

namespace App\Services\Providers;

use Illuminate\Support\Facades\Log;

class EmailProvider implements NotificationProviderInterface
{
    private const SUCCESS_RATE = 0.90;

    public function send(string $recipient, string $message): array
    {
        // Также симулируем задержку и случайные ошибки
        usleep(rand(100000, 500000));

        if (rand(1, 100) > self::SUCCESS_RATE * 100) {
            Log::warning('Email delivery failed', [
                'recipient' => $recipient,
                'provider' => $this->getName(),
            ]);

            return [
                'success' => false,
                'error' => 'Email provider temporarily unavailable',
            ];
        }

        Log::info('Email sent successfully', [
            'recipient' => $recipient,
            'provider' => $this->getName(),
        ]);

        return [
            'success' => true,
        ];
    }

    public function getName(): string
    {
        return 'email_mock_provider';
    }
}
