<?php

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Concerns\HasTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Notification extends Model
{
    use HasFactory, HasUuid, HasTimestamps;

    protected $table = 'notifications';

    protected $fillable = [
        'id',
        'idempotency_key',
        'channel',
        'recipient',
        'message',
        'priority',
        'status',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'channel' => NotificationChannel::class,
        'priority' => NotificationPriority::class,
        'status' => NotificationStatus::class,
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'notification_id', 'id');
    }
}
