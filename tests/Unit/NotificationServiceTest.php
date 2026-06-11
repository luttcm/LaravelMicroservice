<?php

namespace Tests\Unit;

use App\DTOs\SendNotificationDTO;
use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Exceptions\IdempotencyException;
use App\Models\Notification;
use App\Repositories\NotificationRepository;
use App\Services\IdempotencyService;
use App\Services\NotificationService;
use App\Services\Providers\EmailProvider;
use App\Services\Providers\SmsProvider;
use Illuminate\Support\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    private NotificationRepository&MockObject $repositoryMock;
    private IdempotencyService&MockObject $idempotencyMock;
    private SmsProvider&MockObject $smsProviderMock;
    private EmailProvider&MockObject $emailProviderMock;
    private NotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repositoryMock = $this->createMock(NotificationRepository::class);
        $this->idempotencyMock = $this->createMock(IdempotencyService::class);
        $this->smsProviderMock = $this->createMock(SmsProvider::class);
        $this->emailProviderMock = $this->createMock(EmailProvider::class);

        $this->service = new NotificationService(
            $this->repositoryMock,
            $this->idempotencyMock,
            $this->smsProviderMock,
            $this->emailProviderMock,
        );
    }

    private function createNotificationModel(array $data = []): Notification
    {
        $model = new Notification();
        $model->id = $data['id'] ?? 'test-uuid';
        $model->idempotency_key = $data['idempotency_key'] ?? 'test-key';
        $model->channel = $data['channel'] ?? NotificationChannel::SMS;
        $model->recipient = $data['recipient'] ?? '+79001234567';
        $model->message = $data['message'] ?? 'Test message';
        $model->priority = $data['priority'] ?? NotificationPriority::TRANSACTIONAL;
        $model->status = $data['status'] ?? NotificationStatus::QUEUED;
        $model->metadata = $data['metadata'] ?? null;
        $model->created_at = $data['created_at'] ?? now();
        $model->updated_at = $data['updated_at'] ?? now();
        $model->timestamps = false;

        return $model;
    }

    public function test_process_batch_send_creates_notifications(): void
    {
        $dto = new SendNotificationDTO(
            channel: NotificationChannel::SMS,
            recipients: ['+79001234567', '+79007654321'],
            message: 'Test message',
            priority: NotificationPriority::TRANSACTIONAL,
            idempotencyKey: 'batch-key-1',
        );

        $this->idempotencyMock
            ->expects($this->exactly(2))
            ->method('checkOrSet')
            ->willReturnCallback(function (): void {});

        $this->repositoryMock
            ->expects($this->exactly(2))
            ->method('create')
            ->willReturnCallback(function (array $data) {
                return $this->createNotificationModel([
                    'id' => $data['id'],
                    'recipient' => $data['recipient'],
                    'status' => NotificationStatus::QUEUED,
                ]);
            });

        $result = $this->service->processBatchSend($dto);

        $this->assertArrayHasKey('batch_id', $result);
        $this->assertArrayHasKey('notifications', $result);
        $this->assertCount(2, $result['notifications']);

        foreach ($result['notifications'] as $notif) {
            $this->assertArrayHasKey('id', $notif);
            $this->assertArrayHasKey('recipient', $notif);
            $this->assertArrayHasKey('status', $notif);
            $this->assertSame('queued', $notif['status']);
        }
    }

    public function test_process_batch_send_skips_duplicates(): void
    {
        $dto = new SendNotificationDTO(
            channel: NotificationChannel::EMAIL,
            recipients: ['duplicate@test.com'],
            message: 'Duplicate test',
            priority: NotificationPriority::MARKETING,
            idempotencyKey: 'dup-batch',
        );

        $this->idempotencyMock
            ->expects($this->once())
            ->method('checkOrSet')
            ->willThrowException(new IdempotencyException('Duplicate', 'existing-id-123', 409));

        $existingNotification = $this->createNotificationModel([
            'id' => 'existing-id-123',
            'status' => NotificationStatus::DELIVERED,
        ]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with('existing-id-123')
            ->willReturn($existingNotification);

        $result = $this->service->processBatchSend($dto);

        $this->assertCount(1, $result['notifications']);
        $this->assertSame('existing-id-123', $result['notifications'][0]['id']);
        $this->assertSame('delivered', $result['notifications'][0]['status']);
    }

    public function test_process_notification_delivers_successfully(): void
    {
        $notificationId = 'notif-success-1';

        $notification = $this->createNotificationModel([
            'id' => $notificationId,
            'channel' => NotificationChannel::SMS,
            'recipient' => '+79001234567',
            'message' => 'Hello!',
            'status' => NotificationStatus::QUEUED,
        ]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with($notificationId)
            ->willReturn($notification);

        $this->repositoryMock
            ->expects($this->exactly(2))
            ->method('updateStatus')
            ->willReturnCallback(function (string $id, NotificationStatus $status, ?string $error = null) use ($notificationId) {
                static $callCount = 0;
                $callCount++;
                if ($callCount === 1) {
                    $this->assertSame($notificationId, $id);
                    $this->assertSame(NotificationStatus::SENT, $status);
                } elseif ($callCount === 2) {
                    $this->assertSame($notificationId, $id);
                    $this->assertSame(NotificationStatus::DELIVERED, $status);
                }
            });

        $this->smsProviderMock
            ->expects($this->once())
            ->method('send')
            ->with('+79001234567', 'Hello!')
            ->willReturn(['success' => true]);

        $this->service->processNotification($notificationId);
    }

    public function test_process_notification_marks_as_dropped_on_failure(): void
    {
        $notificationId = 'notif-fail-1';

        $notification = $this->createNotificationModel([
            'id' => $notificationId,
            'channel' => NotificationChannel::EMAIL,
            'recipient' => 'fail@test.com',
            'message' => 'Fail test',
            'status' => NotificationStatus::QUEUED,
        ]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with($notificationId)
            ->willReturn($notification);

        $this->repositoryMock
            ->expects($this->exactly(2))
            ->method('updateStatus')
            ->willReturnCallback(function (string $id, NotificationStatus $status, ?string $error = null) use ($notificationId) {
                static $callCount = 0;
                $callCount++;
                if ($callCount === 1) {
                    $this->assertSame($notificationId, $id);
                    $this->assertSame(NotificationStatus::SENT, $status);
                } elseif ($callCount === 2) {
                    $this->assertSame($notificationId, $id);
                    $this->assertSame(NotificationStatus::DROPPED, $status);
                    $this->assertSame('Email provider error', $error);
                }
            });

        $this->emailProviderMock
            ->expects($this->once())
            ->method('send')
            ->with('fail@test.com', 'Fail test')
            ->willReturn(['success' => false, 'error' => 'Email provider error']);

        $this->service->processNotification($notificationId);
    }

    public function test_process_notification_skips_final_status(): void
    {
        $notificationId = 'notif-final-1';

        $notification = $this->createNotificationModel([
            'id' => $notificationId,
            'status' => NotificationStatus::DELIVERED,
        ]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with($notificationId)
            ->willReturn($notification);

        $this->repositoryMock->expects($this->never())->method('updateStatus');
        $this->smsProviderMock->expects($this->never())->method('send');

        $this->service->processNotification($notificationId);
    }

    public function test_get_notification_status_returns_formatted_data(): void
    {
        $notificationId = 'notif-status-1';

        $logMock = $this->createMock(\stdClass::class);
        $logMock->from_status = 'queued';
        $logMock->to_status = 'sent';
        $logMock->error_message = null;
        $logMock->created_at = now();

        $notification = $this->createNotificationModel([
            'id' => $notificationId,
            'channel' => NotificationChannel::SMS,
            'recipient' => '+79001234567',
            'priority' => NotificationPriority::TRANSACTIONAL,
            'status' => NotificationStatus::DELIVERED,
        ]);
        $notification->logs = new Collection([$logMock]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('findWithLogs')
            ->with($notificationId)
            ->willReturn($notification);

        $result = $this->service->getNotificationStatus($notificationId);

        $this->assertNotNull($result);
        $this->assertSame($notificationId, $result['id']);
        $this->assertSame('sms', $result['channel']);
        $this->assertSame('delivered', $result['status']);
        $this->assertCount(1, $result['logs']);
    }

    public function test_get_notification_status_returns_null_when_not_found(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('findWithLogs')
            ->with('non-existent')
            ->willReturn(null);

        $result = $this->service->getNotificationStatus('non-existent');

        $this->assertNull($result);
    }

    public function test_get_subscriber_history_returns_mapped_collection(): void
    {
        $recipient = '+79001112233';

        $notification = $this->createNotificationModel([
            'id' => 'notif-hist-1',
            'channel' => NotificationChannel::SMS,
            'recipient' => $recipient,
            'priority' => NotificationPriority::MARKETING,
            'status' => NotificationStatus::QUEUED,
            'message' => 'History test',
        ]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('findByRecipient')
            ->with($recipient)
            ->willReturn(new Collection([$notification]));

        $result = $this->service->getSubscriberHistory($recipient);

        $this->assertCount(1, $result);
        $this->assertSame('notif-hist-1', $result[0]['id']);
        $this->assertSame('sms', $result[0]['channel']);
        $this->assertSame('queued', $result[0]['status']);
        $this->assertSame('History test', $result[0]['message']);
    }
}
