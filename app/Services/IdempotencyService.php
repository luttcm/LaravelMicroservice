<?php

namespace App\Services;

use App\Exceptions\IdempotencyException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Str;

class IdempotencyService
{
    private const TTL_SECONDS = 86400; // 1 день
    private const KEY_PREFIX = 'idempotency:';

    public function __construct(
        private readonly CacheRepository $cache,
    ) {}

    /**
     * @throws IdempotencyException
     */
    public function checkOrSet(string $idempotencyKey, string $notificationId): void
    {
        $cacheKey = self::KEY_PREFIX . $idempotencyKey;

        $existing = $this->cache->get($cacheKey);

        if ($existing !== null) {
            throw new IdempotencyException(
                "Duplicate request. Existing notification ID: {$existing}",
                $existing
            );
        }

        $this->cache->set($cacheKey, $notificationId, self::TTL_SECONDS);
    }

    public function getExistingNotificationId(string $idempotencyKey): ?string
    {
        $cacheKey = self::KEY_PREFIX . $idempotencyKey;
        $value = $this->cache->get($cacheKey);

        return $value !== null ? (string) $value : null;
    }

    public function generateKey(): string
    {
        return (string) Str::uuid();
    }
}
