<?php

return [
    'idempotency_ttl' => env('IDEMPOTENCY_TTL', 86400),

    'rate_limit' => [
        'allow' => env('NOTIFICATION_RATE_LIMIT', 50),
        'every' => 60,
    ],

    'providers' => [
        'sms' => App\Services\Providers\SmsProvider::class,
        'email' => App\Services\Providers\EmailProvider::class,
    ],
];
