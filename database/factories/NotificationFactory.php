<?php

namespace Database\Factories;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Notification>
 */
class NotificationFactory extends Factory
{
    protected $model = \App\Models\Notification::class;

    public function definition(): array
    {
        return [
            'id' => $this->faker->uuid(),
            'idempotency_key' => $this->faker->uuid(),
            'channel' => $this->faker->randomElement(NotificationChannel::cases())->value,
            'recipient' => $this->faker->phoneNumber(),
            'message' => $this->faker->sentence(),
            'priority' => $this->faker->randomElement(NotificationPriority::cases())->value,
            'status' => $this->faker->randomElement(NotificationStatus::cases())->value,
            'metadata' => ['source' => 'factory'],
        ];
    }
}
