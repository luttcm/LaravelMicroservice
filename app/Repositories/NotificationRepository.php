<?php

namespace App\Repositories;

use App\Enums\NotificationStatus;
use App\Models\Notification;
use App\Models\NotificationLog;
use Illuminate\Support\Collection;

class NotificationRepository
{
    public function create(array $data): Notification
    {
        return Notification::create($data);
    }

    public function findById(string $id): ?Notification
    {
        return Notification::find($id);
    }

    public function findByIdempotencyKey(string $key): ?Notification
    {
        return Notification::where('idempotency_key', $key)->first();
    }

    public function updateStatus(string $id, NotificationStatus $status, ?string $errorMessage = null): void
    {
        $notification = $this->findById($id);
        if (!$notification) {
            return;
        }

        $fromStatus = $notification->status;

        $notification->update(['status' => $status]);

        NotificationLog::create([
            'notification_id' => $id,
            'from_status' => $fromStatus->value,
            'to_status' => $status->value,
            'error_message' => $errorMessage,
        ]);
    }

    public function findByRecipient(string $recipient): Collection
    {
        return Notification::where('recipient', $recipient)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function findWithLogs(string $id): ?Notification
    {
        /** @var Notification|null $notification */
        $notification = Notification::with('logs')->find($id);

        return $notification;
    }
}
