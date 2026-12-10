<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LTOCompliance;
use App\Models\MechanicMedia;
use App\Models\User;
use App\Models\WalletTopupRequest;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminPrivateFileController extends Controller
{
    public function mechanicMedia(Request $request, MechanicMedia $media)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($media->disk());
        abort_unless($storage->exists($media->file_path), 404);

        return $storage->response($media->file_path);
    }

    public function topupReceipt(Request $request, WalletTopupRequest $topup)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('private');
        abort_unless($storage->exists($topup->receipt_image_path), 404);

        return $storage->response($topup->receipt_image_path);
    }

    public function riderId(Request $request, User $user, string $slot)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $path = match ($slot) {
            'front' => $user->gov_id_front_path,
            'back' => $user->gov_id_back_path,
            'selfie' => $user->gov_id_selfie_path,
            default => null,
        };

        abort_unless(filled($path), 404);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('private');
        abort_unless($storage->exists($path), 404);

        return $storage->response($path);
    }

    public function ltoDocument(Request $request, LTOCompliance $ltoCompliance, string $slot = 'cr')
    {
        abort_unless($request->user()?->isAdmin(), 403);
        abort_unless(in_array($slot, ['cr', 'or'], true), 404);

        $path = $ltoCompliance->resolveDocumentPath($slot);
        abort_unless(filled($path), 404);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('private');
        abort_unless($storage->exists($path), 404);

        return $storage->response($path);
    }
}