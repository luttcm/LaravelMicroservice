<?php

namespace Tests\Feature;

use App\Enums\NotificationPriority;
use App\Jobs\SendNotificationJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PrioritizationTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    private const API_SEND = '/api/notifications/send';

    public function test_transactional_priority_uses_high_priority_queue(): void
    {
        Queue::fake();

        $payload = [
            'channel' => 'sms',
            'recipients' => ['+79001234567'],
            'message' => 'Transactional SMS',
            'priority' => 'transactional',
            'idempotency_key' => 'tx-key-' . $this->faker->uuid(),
        ];

        $this->postJson(self::API_SEND, $payload)->assertStatus(202);

        Queue::assertPushed(function (SendNotificationJob $job) {
            return $job->queue === 'high_priority';
        });
    }

    public function test_marketing_priority_uses_default_queue(): void
    {
        Queue::fake();

        $payload = [
            'channel' => 'email',
            'recipients' => ['user@test.com'],
            'message' => 'Marketing email',
            'priority' => 'marketing',
            'idempotency_key' => 'mkt-key-' . $this->faker->uuid(),
        ];

        $this->postJson(self::API_SEND, $payload)->assertStatus(202);

        Queue::assertPushed(function (SendNotificationJob $job) {
            return $job->queue === 'default';
        });
    }

    public function test_notification_priority_enum_queue_name(): void
    {
        $this->assertSame('high_priority', NotificationPriority::TRANSACTIONAL->queueName());
        $this->assertSame('default', NotificationPriority::MARKETING->queueName());
    }

    public function test_notification_priority_enum_is_high_priority(): void
    {
        $this->assertTrue(NotificationPriority::TRANSACTIONAL->isHighPriority());
        $this->assertFalse(NotificationPriority::MARKETING->isHighPriority());
    }

    public function test_mixed_priorities_in_single_request(): void
    {
        Queue::fake();

        $txPayload = [
            'channel' => 'sms',
            'recipients' => ['+79001111111'],
            'message' => 'TX',
            'priority' => 'transactional',
            'idempotency_key' => 'tx-mix-' . $this->faker->uuid(),
        ];

        $mktPayload = [
            'channel' => 'email',
            'recipients' => ['user@test.com'],
            'message' => 'MKT',
            'priority' => 'marketing',
            'idempotency_key' => 'mkt-mix-' . $this->faker->uuid(),
        ];

        $this->postJson(self::API_SEND, $txPayload)->assertStatus(202);
        $this->postJson(self::API_SEND, $mktPayload)->assertStatus(202);

        Queue::assertPushed(function (SendNotificationJob $job) {
            return $job->queue === 'high_priority';
        });

        Queue::assertPushed(function (SendNotificationJob $job) {
            return $job->queue === 'default';
        });
    }
}
