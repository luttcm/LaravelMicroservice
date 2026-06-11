<?php

namespace App\Services;

use App\DTOs\SendNotificationDTO;
use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Exceptions\IdempotencyException;
use App\Repositories\NotificationRepository;
use App\Services\Providers\EmailProvider;
use App\Services\Providers\NotificationProviderInterface;
use App\Services\Providers\SmsProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NotificationService
{
    public function __construct(
        private readonly NotificationRepository $repository,
        private readonly IdempotencyService $idempotencyService,
        private readonly SmsProvider $smsProvider,
        private readonly EmailProvider $emailProvider,
    ) {}

    /**
     * Отправляем пачку уведомлений
     * @return array{batch_id: string, notifications: array}
     */
    public function processBatchSend(SendNotificationDTO $dto): array
    {
        $batchId = (string) Str::uuid();
        $notifications = [];

        foreach ($dto->recipients as $recipient) {
            $notificationId = (string) Str::uuid();

            try {
                $this->idempotencyService->checkOrSet(
                    $dto->idempotencyKey . ':' . $recipient,
                    $notificationId
                );
            } catch (IdempotencyException $e) {
                $existing = $this->repository->findById($e->getExistingNotificationId());
                if ($existing) {
                    $notifications[] = [
                        'id' => $existing->id,
                        'recipient' => $recipient,
                        'status' => $existing->status->value,
                        'should_dispatch' => false,
                    ];
                }
                continue;
            }

            $notification = $this->repository->create([
                'id' => $notificationId,
                'idempotency_key' => $dto->idempotencyKey . ':' . $recipient,
                'channel' => $dto->channel->value,
                'recipient' => $recipient,
                'message' => $dto->message,
                'priority' => $dto->priority->value,
                'status' => NotificationStatus::QUEUED->value,
                'metadata' => [
                    'batch_id' => $batchId,
                ],
            ]);

            $notifications[] = [
                'id' => $notification->id,
                'recipient' => $recipient,
                'status' => $notification->status->value,
                'should_dispatch' => true,
            ];
        }

        return [
            'batch_id' => $batchId,
            'notifications' => $notifications,
        ];
    }

    /**
     * Отправляем уведомление и обновляем статус в зависимости от результата.
     */
    public function processNotification(string $notificationId): void
    {
        $notification = $this->repository->findById($notificationId);

        if (!$notification) {
            Log::error('Notification not found for processing', ['id' => $notificationId]);
            return;
        }

        if ($notification->status->isFinal()) {
            return;
        }

        $this->repository->updateStatus($notificationId, NotificationStatus::SENT);

        $provider = $this->getProvider($notification->channel);
        $result = $provider->send($notification->recipient, $notification->message);

        if ($result['success']) {
            $this->repository->updateStatus($notificationId, NotificationStatus::DELIVERED);
        } else {
            $this->repository->updateStatus(
                $notificationId,
                NotificationStatus::DROPPED,
                $result['error'] ?? 'Unknown error'
            );
        }
    }

    /**
     * Получить статус уведомления
     */
    public function getNotificationStatus(string $id): ?array
    {
        $notification = $this->repository->findWithLogs($id);

        if (!$notification) {
            return null;
        }

        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\NotificationLog> $logs */
        $logs = $notification->logs;

        return [
            'id' => $notification->id,
            'channel' => $notification->channel->value,
            'recipient' => $notification->recipient,
            'priority' => $notification->priority->value,
            'status' => $notification->status->value,
            'created_at' => $notification->created_at->toIso8601String(),
            'updated_at' => $notification->updated_at->toIso8601String(),
            'logs' => $logs->map(fn (\App\Models\NotificationLog $log) => [
                'from_status' => $log->from_status,
                'to_status' => $log->to_status,
                'error_message' => $log->error_message,
                'created_at' => $log->created_at->toIso8601String(),
            ]),
        ];
    }

    /**
     * Получить историю уведомлений подписчика.
     */
    public function getSubscriberHistory(string $recipient): Collection
    {
        return $this->repository->findByRecipient($recipient)
            ->map(fn ($notification) => [
                'id' => $notification->id,
                'channel' => $notification->channel->value,
                'priority' => $notification->priority->value,
                'status' => $notification->status->value,
                'message' => $notification->message,
                'created_at' => $notification->created_at->toIso8601String(),
            ]);
    }

    private function getProvider(NotificationChannel $channel): NotificationProviderInterface
    {
        return match ($channel) {
            NotificationChannel::SMS => $this->smsProvider,
            NotificationChannel::EMAIL => $this->emailProvider,
        };
    }
}
