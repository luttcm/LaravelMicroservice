<?php

namespace Tests\Feature;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use App\Models\NotificationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SendNotificationTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    private const API_SEND = '/api/notifications/send';

    public function test_send_notification_returns_202_with_batch_id(): void
    {
        Queue::fake();

        $payload = [
            'channel' => 'sms',
            'recipients' => ['+79001234567'],
            'message' => 'Test SMS message',
            'priority' => 'transactional',
            'idempotency_key' => 'test-idem-' . $this->faker->uuid(),
        ];

        $response = $this->postJson(self::API_SEND, $payload);

        $response->assertStatus(202);
        $response->assertJsonStructure([
            'data' => [
                'batch_id',
                'notifications' => [
                    '*' => ['id', 'recipient', 'status'],
                ],
            ],
        ]);

        $response->assertJsonPath('data.notifications.0.status', 'queued');
        $response->assertJsonPath('data.notifications.0.recipient', '+79001234567');

        $notificationId = $response->json('data.notifications.0.id');
        $this->assertDatabaseHas('notifications', [
            'id' => $notificationId,
            'channel' => 'sms',
            'recipient' => '+79001234567',
            'priority' => 'transactional',
            'status' => 'queued',
        ]);

        Queue::assertPushed(\App\Jobs\SendNotificationJob::class, 1);
    }

    public function test_send_notification_validates_required_fields(): void
    {
        $response = $this->postJson(self::API_SEND, []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'channel', 'recipients', 'message', 'priority', 'idempotency_key',
        ]);
    }

    public function test_send_notification_validates_channel_enum(): void
    {
        $payload = [
            'channel' => 'invalid_channel',
            'recipients' => ['test@test.com'],
            'message' => 'Test',
            'priority' => 'transactional',
            'idempotency_key' => 'test-idem-123',
        ];

        $response = $this->postJson(self::API_SEND, $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['channel']);
    }

    public function test_send_notification_validates_priority_enum(): void
    {
        $payload = [
            'channel' => 'email',
            'recipients' => ['test@test.com'],
            'message' => 'Test',
            'priority' => 'invalid_priority',
            'idempotency_key' => 'test-idem-123',
        ];

        $response = $this->postJson(self::API_SEND, $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['priority']);
    }

    public function test_send_notification_validates_recipients_max_1000(): void
    {
        $payload = [
            'channel' => 'email',
            'recipients' => range(1, 1001),
            'message' => 'Test',
            'priority' => 'marketing',
            'idempotency_key' => 'test-idem-123',
        ];

        $response = $this->postJson(self::API_SEND, $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['recipients']);
    }

    public function test_send_notification_validates_message_max_5000(): void
    {
        $payload = [
            'channel' => 'email',
            'recipients' => ['test@test.com'],
            'message' => str_repeat('A', 5001),
            'priority' => 'marketing',
            'idempotency_key' => 'test-idem-123',
        ];

        $response = $this->postJson(self::API_SEND, $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['message']);
    }

    public function test_send_notification_with_multiple_recipients(): void
    {
        Queue::fake();

        $payload = [
            'channel' => 'email',
            'recipients' => ['user1@test.com', 'user2@test.com', 'user3@test.com'],
            'message' => 'Mass email',
            'priority' => 'marketing',
            'idempotency_key' => 'batch-idem-' . $this->faker->uuid(),
        ];

        $response = $this->postJson(self::API_SEND, $payload);

        $response->assertStatus(202);
        $response->assertJsonCount(3, 'data.notifications');

        $this->assertDatabaseCount('notifications', 3);

        Queue::assertPushed(\App\Jobs\SendNotificationJob::class, 3);
    }

    public function test_health_endpoint(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'timestamp',
        ]);
        $response->assertJsonPath('status', 'ok');
    }

    public function test_get_notification_status_returns_404_for_unknown(): void
    {
        $response = $this->getJson('/api/notifications/unknown-id');

        $response->assertStatus(404);
        $response->assertJson([
            'error' => 'Notification not found',
        ]);
    }

    public function test_get_notification_status_returns_full_info(): void
    {
        /** @var Notification $notification */
        $notification = Notification::factory()->create([
            'channel' => 'sms',
            'recipient' => '+79001234567',
            'priority' => 'transactional',
            'status' => 'delivered',
        ]);

        NotificationLog::create([
            'notification_id' => $notification->id,
            'from_status' => 'queued',
            'to_status' => 'sent',
            'error_message' => null,
        ]);

        NotificationLog::create([
            'notification_id' => $notification->id,
            'from_status' => 'sent',
            'to_status' => 'delivered',
            'error_message' => null,
        ]);

        $response = $this->getJson("/api/notifications/{$notification->id}");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'id', 'channel', 'recipient', 'priority', 'status',
                'created_at', 'updated_at', 'logs',
            ],
        ]);
        $response->assertJsonPath('data.id', $notification->id);
        $response->assertJsonPath('data.status', 'delivered');
        $response->assertJsonCount(2, 'data.logs');
    }

    public function test_subscriber_history_returns_empty_array_for_unknown(): void
    {
        $response = $this->getJson('/api/notifications/subscriber/unknown@test.com');

        $response->assertStatus(200);
        $response->assertJson([
            'data' => [],
        ]);
    }

    public function test_subscriber_history_returns_notifications(): void
    {
        $recipient = 'subscriber@test.com';

        Notification::factory()->count(3)->create([
            'recipient' => $recipient,
        ]);

        $response = $this->getJson("/api/notifications/subscriber/{$recipient}");

        $response->assertStatus(200);
        $response->assertJsonCount(3, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'channel', 'priority', 'status', 'message', 'created_at'],
            ],
        ]);
    }
}
