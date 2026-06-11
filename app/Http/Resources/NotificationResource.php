<?php

namespace App\Http\Resources;

use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Notification $resource
 */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'channel' => $this->resource->channel->value,
            'recipient' => $this->resource->recipient,
            'message' => $this->resource->message,
            'priority' => $this->resource->priority->value,
            'status' => $this->resource->status->value,
            'created_at' => $this->resource->created_at->toIso8601String(),
            'updated_at' => $this->resource->updated_at->toIso8601String(),
            'logs' => NotificationLogResource::collection($this->whenLoaded('logs')),
        ];
    }
}
