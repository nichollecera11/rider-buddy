<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $limit = max(1, min(50, (int) $request->query('limit', 30)));
        $category = $request->query('category');

        $query = AppNotification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id');

        if (is_string($category) && in_array($category, ['emergency', 'kyc', 'system'], true)) {
            $query->where('category', $category);
        }

        $items = $query->limit($limit)->get();
        $unreadCount = AppNotification::where('user_id', $user->id)
            ->unread()
            ->count();

        return response()->json([
            'data' => $items->map(function ($n) {
                /** @var AppNotification $n */
                return $n->toApiPayload();
            })->values(),
            'meta' => [
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $unreadCount = AppNotification::where('user_id', $request->user()->id)
            ->unread()
            ->count();

        return response()->json([
            'data' => [
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    public function markAsRead(Request $request, AppNotification $notification): JsonResponse
    {
        $user = $request->user();

        if ((int) $notification->user_id !== (int) $user->id) {
            abort(403, 'You do not have access to this notification.');
        }

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        $unreadCount = AppNotification::where('user_id', $user->id)
            ->unread()
            ->count();

        return response()->json([
            'data' => $notification->toApiPayload(),
            'meta' => [
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = $request->user();

        $updatedCount = AppNotification::where('user_id', $user->id)
            ->unread()
            ->update(['read_at' => now()]);

        return response()->json([
            'data' => [
                'updated_count' => $updatedCount,
                'unread_count' => 0,
            ],
        ]);
    }
}