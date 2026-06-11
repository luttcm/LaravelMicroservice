<?php

namespace App\Services\Providers;

use Illuminate\Support\Facades\Log;

class SmsProvider implements NotificationProviderInterface
{
    private const SUCCESS_RATE = 0.85;

    public function send(string $recipient, string $message): array
    {
        // Симулируем задержку и случайные ошибки
        usleep(rand(50000, 200000));

        if (rand(1, 100) > self::SUCCESS_RATE * 100) {
            Log::warning('SMS delivery failed', [
                'recipient' => $recipient,
                'provider' => $this->getName(),
            ]);

            return [
                'success' => false,
                'error' => 'SMS provider temporarily unavailable',
            ];
        }

        Log::info('SMS sent successfully', [
            'recipient' => $recipient,
            'provider' => $this->getName(),
        ]);

        return [
            'success' => true,
        ];
    }

    public function getName(): string
    {
        return 'sms_mock_provider';
    }
}
