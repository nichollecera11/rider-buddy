<?php

use App\Http\Controllers\Admin\AdminPrivateFileController;
use Illuminate\Support\Facades\Route;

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
});