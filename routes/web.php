<?php

use App\Http\Controllers\Admin\AdminPrivateFileController;
use Illuminate\Support\Facades\Route;
use App\Models\Message;
use Illuminate\Filesystem\FilesystemAdapter;

Route::view('/', 'welcome');

Route::middleware(['auth'])->prefix('admin/private-files')->group(function () {
    Route::get('/media/{media}', [AdminPrivateFileController::class, 'mechanicMedia'])
        ->name('admin.private.media');

    Route::get('/topup-receipt/{topup}', [AdminPrivateFileController::class, 'topupReceipt'])
        ->name('admin.private.topup-receipt');

    Route::get('/rider-id/{user}/{slot}', [AdminPrivateFileController::class, 'riderId'])
        ->whereIn('slot', ['front', 'back', 'selfie'])
        ->name('admin.private.rider-id');

    Route::get('/lto-document/{ltoCompliance}/{slot?}', [AdminPrivateFileController::class, 'ltoDocument'])
        ->name('admin.private.lto-document');
    Route::get('/chat-attachment/{message}', function (Request $request, Message $message) {
        abort_unless($request->user()?->isAdmin(), 403);
        abort_unless($message->hasAttachment(), 404);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('private');
        abort_unless($storage->exists($message->attachment_path), 404);

        return $storage->response($message->attachment_path);
    })->name('admin.private.chat-attachment');
});