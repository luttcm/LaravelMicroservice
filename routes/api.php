<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [NotificationController::class, 'health']);

Route::prefix('notifications')->group(function () {
    Route::post('/send', [NotificationController::class, 'send']);
    Route::get('/subscriber/{recipient}', [NotificationController::class, 'subscriberHistory']);
    Route::get('/{id}', [NotificationController::class, 'status']);
});
