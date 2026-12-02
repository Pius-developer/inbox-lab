<?php

use App\Http\Controllers\InboxController;
use App\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');
Route::inertia('docs', 'docs')->name('docs');

Route::middleware(['auth'])->group(function () {
    Route::redirect('dashboard', '/inboxes')->name('dashboard');

    Route::get('inboxes', [InboxController::class, 'index'])->name('inboxes.index');
    Route::post('inboxes', [InboxController::class, 'store'])->middleware('throttle:10,1')->name('inboxes.store');
    Route::get('inboxes/{inbox}/settings', [InboxController::class, 'settings'])->name('inboxes.settings');
    Route::patch('inboxes/{inbox}', [InboxController::class, 'update'])->name('inboxes.update');
    Route::delete('inboxes/{inbox}', [InboxController::class, 'destroy'])->name('inboxes.destroy');
    Route::post('inboxes/{inbox}/key', [InboxController::class, 'rotate'])->name('inboxes.rotate');
    Route::post('inboxes/{inbox}/sample', [InboxController::class, 'sample'])->middleware('throttle:20,1')->name('inboxes.sample');
    Route::delete('inboxes/{inbox}/messages', [InboxController::class, 'clear'])->name('inboxes.clear');
    Route::get('inboxes/{inbox}/{message?}', [InboxController::class, 'show'])->whereNumber('message')->name('inboxes.show');

    Route::get('messages/{message}/eml', [MessageController::class, 'eml'])->name('messages.eml');
    Route::post('messages/{message}/recheck', [MessageController::class, 'recheck'])->middleware('throttle:20,1')->name('messages.recheck');
    Route::delete('messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
});

// Loaded by the sandboxed preview frame, which has no login cookie: these links are signed and expire.
Route::middleware('signed')->group(function () {
    Route::get('preview/{message}', [MessageController::class, 'preview'])->name('messages.preview');
    Route::get('preview/{message}/attachments/{attachment}', [MessageController::class, 'attachment'])->name('messages.attachment');
});

require __DIR__.'/settings.php';
