<?php

namespace App\Services;

use App\Events\NotificationReceived;
use App\Jobs\SendExpoPushJob;
use App\Models\AppNotification;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function notify(
        int $userId,
        string $category,
        string $type,
        string $title,
        string $body,
        ?string $actionRoute = null,
        array $meta = [],
        bool $sendPush = true,
    ): AppNotification {
        $notification = AppNotification::create([
            'user_id' => $userId,
            'category' => $category,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'action_route' => $actionRoute,
            'meta' => $meta ?: null,
        ]);

        $payload = $notification->toApiPayload();
        $unreadCount = AppNotification::where('user_id', $userId)
            ->unread()
            ->count();

        try {
            broadcast(new NotificationReceived(
                recipientId: $userId,
                notification: $payload,
                unreadCount: $unreadCount,
            ));
        } catch (\Throwable $e) {
            Log::warning("Notification broadcast failed [User #{$userId}]: " . $e->getMessage());
        }

        if ($sendPush) {
            try {
                SendExpoPushJob::dispatch(
                    userId: $userId,
                    title: $title,
                    body: $body,
                    data: array_merge($meta, [
                        'type' => 'app_notification',
                        'notification_id' => $notification->id,
                        'notification_type' => $type,
                        'category' => $category,
                        'action_route' => $actionRoute,
                    ]),
                    channelId: $category === 'emergency' ? 'sos-alerts' : 'system-alerts',
                );
            } catch (\Throwable $e) {
                Log::warning("Notification push dispatch failed [User #{$userId}]: " . $e->getMessage());
            }
        }

        return $notification;
    }
}