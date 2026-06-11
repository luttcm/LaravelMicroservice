<?php

namespace Tests\Unit;

use App\Exceptions\IdempotencyException;
use App\Services\IdempotencyService;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class IdempotencyServiceTest extends TestCase
{
    private CacheRepository|MockInterface $cacheMock;
    private IdempotencyService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacheMock = Mockery::mock(CacheRepository::class);
        $this->service = new IdempotencyService($this->cacheMock);
    }

    public function test_check_or_set_creates_new_entry(): void
    {
        $idempotencyKey = 'test-key-123';
        $notificationId = 'notif-uuid-456';

        $this->cacheMock
            ->shouldReceive('get')
            ->once()
            ->with('idempotency:' . $idempotencyKey)
            ->andReturn(null);

        $this->cacheMock
            ->shouldReceive('set')
            ->once()
            ->with('idempotency:' . $idempotencyKey, $notificationId, 86400)
            ->andReturn(true);

        $this->service->checkOrSet($idempotencyKey, $notificationId);

        $this->assertTrue(true);
    }

    public function test_check_or_set_throws_on_duplicate(): void
    {
        $idempotencyKey = 'dup-key';
        $notificationId = 'existing-notif-id';

        $this->cacheMock
            ->shouldReceive('get')
            ->once()
            ->with('idempotency:' . $idempotencyKey)
            ->andReturn($notificationId);

        $this->expectException(IdempotencyException::class);
        $this->expectExceptionCode(409);
        $this->expectExceptionMessage("Duplicate request. Existing notification ID: {$notificationId}");

        $this->service->checkOrSet($idempotencyKey, 'new-notif-id');
    }

    public function test_get_existing_notification_id_returns_null_when_not_found(): void
    {
        $this->cacheMock
            ->shouldReceive('get')
            ->once()
            ->with('idempotency:unknown-key')
            ->andReturn(null);

        $result = $this->service->getExistingNotificationId('unknown-key');

        $this->assertNull($result);
    }

    public function test_get_existing_notification_id_returns_string_when_found(): void
    {
        $this->cacheMock
            ->shouldReceive('get')
            ->once()
            ->with('idempotency:known-key')
            ->andReturn('notif-789');

        $result = $this->service->getExistingNotificationId('known-key');

        $this->assertSame('notif-789', $result);
    }

    public function test_generate_key_returns_uuid(): void
    {
        $key = $this->service->generateKey();

        $this->assertIsString($key);
        $this->assertTrue(strlen($key) === 36);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $key
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
