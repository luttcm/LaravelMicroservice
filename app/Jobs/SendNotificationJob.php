<?php

namespace App\Jobs;

use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $maxExceptions = 3;

    /**
     * Создаем новый экземпляр задачи
      *
      * @param string $notificationId
      * @param string $queueName
     */
    public function __construct(
        private readonly string $notificationId,
        private readonly string $queueName,
    ) {}

    /**
     * Получить интервалы ретраев
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    /**
     * Запустить задачу
     * @param NotificationService $notificationService
     */
    public function handle(NotificationService $notificationService): void
    {
        Log::info('Processing notification', [
            'notification_id' => $this->notificationId,
            'queue' => $this->queueName,
            'attempt' => $this->attempts(),
        ]);

        $notificationService->processNotification($this->notificationId);
    }

    /**
     * Обработка неудачных попыток
     * @param \Throwable $exception
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Notification job failed permanently', [
            'notification_id' => $this->notificationId,
            'queue' => $this->queueName,
            'error' => $exception->getMessage(),
        ]);
    }
}
