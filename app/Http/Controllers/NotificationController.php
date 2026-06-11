<?php

namespace App\Http\Controllers;

use App\DTOs\SendNotificationDTO;
use App\Http\Requests\SendNotificationRequest;
use App\Http\Resources\NotificationResource;
use App\Jobs\SendNotificationJob;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * Отправить уведомление или пачку уведомлений
     *
     * @param SendNotificationRequest $request
     * @return JsonResponse
     */
    public function send(SendNotificationRequest $request): JsonResponse
    {
        $dto = SendNotificationDTO::fromRequest($request->validated());

        $result = $this->notificationService->processBatchSend($dto);

        foreach ($result['notifications'] as $notification) {
            if (($notification['should_dispatch'] ?? false) === true) {
                SendNotificationJob::dispatch(
                    $notification['id'],
                    $dto->priority->queueName()
                )->onQueue($dto->priority->queueName());
            }
        }

        return response()->json(['data' => $result], 202);
    }

    /**
     * Получить статус уведомления
     *
     * @param string $id
     * @return JsonResponse
     */
    public function status(string $id): JsonResponse
    {
        $notification = $this->notificationService->getNotificationStatus($id);

        if (!$notification) {
            return response()->json([
                'error' => 'Notification not found',
            ], 404);
        }

        return response()->json(['data' => $notification]);
    }

    /**
     * Получить историю уведомлений для подписчика.
     *
     * @param string $recipient
     * @return JsonResponse
     */
    public function subscriberHistory(string $recipient): JsonResponse
    {
        $history = $this->notificationService->getSubscriberHistory($recipient);

        return response()->json(['data' => $history]);
    }

    /**
     * Проверка сервиса
     *
     * @return JsonResponse
     */
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
