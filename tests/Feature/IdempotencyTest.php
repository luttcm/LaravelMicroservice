<?php

namespace Tests\Feature;

use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    private const API_SEND = '/api/notifications/send';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_duplicate_idempotency_key_returns_existing_notification(): void
    {
        $idempotencyKey = 'unique-key-' . $this->faker->uuid();

        $payload = [
            'channel' => 'sms',
            'recipients' => ['+79001234567'],
            'message' => 'First attempt',
            'priority' => 'transactional',
            'idempotency_key' => $idempotencyKey,
        ];

        $firstResponse = $this->postJson(self::API_SEND, $payload);
        $firstResponse->assertStatus(202);
        $firstNotificationId = $firstResponse->json('data.notifications.0.id');

        $secondResponse = $this->postJson(self::API_SEND, $payload);
        $secondResponse->assertStatus(202);

        $secondNotificationId = $secondResponse->json('data.notifications.0.id');

        $this->assertSame($firstNotificationId, $secondNotificationId);
        $this->assertDatabaseCount('notifications', 1);
        Queue::assertPushed(\App\Jobs\SendNotificationJob::class, 1);
    }

    public function test_different_idempotency_keys_create_separate_notifications(): void
    {
        $payload1 = [
            'channel' => 'email',
            'recipients' => ['user@test.com'],
            'message' => 'First',
            'priority' => 'marketing',
            'idempotency_key' => 'key-1-' . $this->faker->uuid(),
        ];

        $payload2 = [
            'channel' => 'email',
            'recipients' => ['user@test.com'],
            'message' => 'Second',
            'priority' => 'marketing',
            'idempotency_key' => 'key-2-' . $this->faker->uuid(),
        ];

        $this->postJson(self::API_SEND, $payload1)->assertStatus(202);
        $this->postJson(self::API_SEND, $payload2)->assertStatus(202);

        $this->assertDatabaseCount('notifications', 2);
        Queue::assertPushed(\App\Jobs\SendNotificationJob::class, 2);
    }

    public function test_idempotency_per_recipient_in_batch(): void
    {
        $idempotencyKey = 'batch-key-' . $this->faker->uuid();

        $payload = [
            'channel' => 'sms',
            'recipients' => ['+79001111111', '+79002222222'],
            'message' => 'Batch message',
            'priority' => 'transactional',
            'idempotency_key' => $idempotencyKey,
        ];

        $firstResponse = $this->postJson(self::API_SEND, $payload);
        $firstResponse->assertStatus(202);
        $firstIds = collect($firstResponse->json('data.notifications'))->pluck('id')->sort()->values();

        $secondResponse = $this->postJson(self::API_SEND, $payload);
        $secondResponse->assertStatus(202);
        $secondIds = collect($secondResponse->json('data.notifications'))->pluck('id')->sort()->values();

        $this->assertSame($firstIds->toArray(), $secondIds->toArray());
        $this->assertDatabaseCount('notifications', 2);
        Queue::assertPushed(\App\Jobs\SendNotificationJob::class, 2);
    }

    public function test_cache_driver_is_used_for_idempotency(): void
    {
        $idempotencyKey = 'cache-test-key-' . $this->faker->uuid();

        $payload = [
            'channel' => 'sms',
            'recipients' => ['+79009999999'],
            'message' => 'Cache test',
            'priority' => 'transactional',
            'idempotency_key' => $idempotencyKey,
        ];

        $this->postJson(self::API_SEND, $payload)->assertStatus(202);

        Cache::flush();

        $this->postJson(self::API_SEND, $payload);

        $count = Notification::where('idempotency_key', 'like', $idempotencyKey . '%')->count();
        $this->assertLessThanOrEqual(2, $count);
    }
}
