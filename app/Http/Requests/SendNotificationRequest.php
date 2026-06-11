<?php

namespace App\Http\Requests;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class SendNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'channel' => ['required', 'string', new Enum(NotificationChannel::class)],
            'recipients' => ['required', 'array', 'min:1', 'max:1000'],
            'recipients.*' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'priority' => ['required', 'string', new Enum(NotificationPriority::class)],
            'idempotency_key' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'recipients.max' => 'Maximum 1000 recipients per request.',
            'recipients.*.max' => 'Each recipient ID must not exceed 255 characters.',
            'message.max' => 'Message must not exceed 5000 characters.',
        ];
    }
}
