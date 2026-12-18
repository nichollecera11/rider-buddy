<?php

namespace App\Services;

use App\Models\UserDeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExpoPushService
{
    private const EXPO_PUSH_ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    public function sendToUser(
        int $userId,
        string $title,
        string $body,
        array $data = [],
        string $channelId = 'default'
    ): void {
        $tokens = UserDeviceToken::query()
            ->where('user_id', $userId)
            ->pluck('expo_push_token')
            ->filter(fn (string $t) => str_starts_with($t, 'ExponentPushToken[') || str_starts_with($t, 'ExpoPushToken['))
            ->values();

        if ($tokens->isEmpty()) {
            return;
        }

        foreach ($tokens->chunk(100) as $chunk) {
            $messages = $chunk->map(fn (string $token) => [
                'to' => $token,
                'sound' => 'default',
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'channelId' => $channelId,
                'priority' => 'high',
            ])->values()->all();

            try {
                $response = Http::timeout(10)
                    ->acceptJson()
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                    ])
                    ->post(self::EXPO_PUSH_ENDPOINT, $messages);

                if (!$response->successful()) {
                    Log::warning('Expo push request failed', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                    continue;
                }

                $tickets = $response->json('data', []);
                $tokenList = $chunk->values()->all();
                $invalidTokens = [];

                foreach ($tickets as $idx => $ticket) {
                    if (
                        ($ticket['status'] ?? null) === 'error'
                        && ($ticket['details']['error'] ?? null) === 'DeviceNotRegistered'
                        && isset($tokenList[$idx])
                    ) {
                        $invalidTokens[] = $tokenList[$idx];
                    }
                }

                if (!empty($invalidTokens)) {
                    UserDeviceToken::whereIn('expo_push_token', $invalidTokens)->delete();
                }
            } catch (\Throwable $e) {
                Log::warning('Expo push delivery exception: ' . $e->getMessage());
            }
        }
    }
}