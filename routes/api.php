<?php

use App\Http\Controllers\Api\CaptureController;
use App\Http\Middleware\AuthenticateInbox;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware([AuthenticateInbox::class, 'throttle:capture'])->group(function () {
    Route::post('send', [CaptureController::class, 'send'])->name('api.send');
    Route::post('send/raw', [CaptureController::class, 'raw'])->name('api.send.raw');
    Route::get('messages', [CaptureController::class, 'index'])->name('api.messages');
    Route::get('messages/{id}', [CaptureController::class, 'show'])->whereNumber('id')->name('api.messages.show');
    Route::delete('messages', [CaptureController::class, 'clear'])->name('api.messages.clear');
});
