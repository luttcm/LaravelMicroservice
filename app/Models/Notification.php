<?php

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $idempotency_key
 * @property NotificationChannel $channel
 * @property string $recipient
 * @property string $message
 * @property NotificationPriority $priority
 * @property NotificationStatus $status
 * @property array|null $metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Collection<NotificationLog> $logs
 *
 * @method static Notification create(array $attributes = [])
 * @method static Notification|null find(string $id)
 * @method static \Illuminate\Database\Eloquent\Builder where(\Closure|string|array $column, mixed $operator = null, mixed $value = null, string $boolean = 'and')
 * @method static \Illuminate\Database\Eloquent\Builder with(string|array $relations)
 * @method static \Illuminate\Database\Eloquent\Builder orderBy(\Closure|string|array $column, string $direction = 'asc')
 */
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
