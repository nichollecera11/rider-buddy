<?php

use App\Models\MechanicMedia;
use App\Models\WalletTopupRequest;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use App\Models\LTOCompliance;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth'])->prefix('admin/private-files')->group(function () {
    Route::get('/media/{media}', function (Request $request, MechanicMedia $media) {
        abort_unless($request->user()?->isAdmin(), 403);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($media->disk());
        abort_unless($storage->exists($media->file_path), 404);

        return $storage->response($media->file_path);
    })->name('admin.private.media');

    Route::get('/topup-receipt/{topup}', function (Request $request, WalletTopupRequest $topup) {
        abort_unless($request->user()?->isAdmin(), 403);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('private');
        abort_unless($storage->exists($topup->receipt_image_path), 404);

        return $storage->response($topup->receipt_image_path);
    })->name('admin.private.topup-receipt');
    Route::get('/lto-document/{ltoCompliance}', function (Request $request, LTOCompliance $ltoCompliance) {
        abort_unless($request->user()?->isAdmin(), 403);

        $path = $ltoCompliance->media()->latest('id')->value('file_path')
            ?? $ltoCompliance->file_path;

        abort_unless(filled($path), 404);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('private');
        abort_unless($storage->exists($path), 404);

        return $storage->response($path);
    })->name('admin.private.lto-document');
});