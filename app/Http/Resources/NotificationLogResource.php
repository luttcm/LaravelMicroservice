<?php

namespace App\Http\Resources;

use App\Models\NotificationLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property NotificationLog $resource
 */
class NotificationLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'from_status' => $this->resource->from_status,
            'to_status' => $this->resource->to_status,
            'error_message' => $this->resource->error_message,
            'created_at' => $this->resource->created_at->toIso8601String(),
        ];
    }
}
