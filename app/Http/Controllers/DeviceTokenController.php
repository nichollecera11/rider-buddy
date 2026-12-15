<?php

namespace App\Http\Controllers;

use App\Models\UserDeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'expo_push_token' => [
                'required',
                'string',
                'max:255',
                'regex:/^Expo(nent)?PushToken\[[^\]]+\]$/',
            ],
            'platform' => ['nullable', 'string', 'in:android,ios,unknown'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $token = UserDeviceToken::query()->updateOrCreate(
            ['expo_push_token' => $validated['expo_push_token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $validated['platform'] ?? 'android',
                'device_name' => $validated['device_name'] ?? null,
                'last_seen_at' => now(),
            ]
        );

        return response()->json([
            'message' => 'Device push token registered.',
            'data' => [
                'id' => $token->id,
                'platform' => $token->platform,
            ],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'expo_push_token' => ['required', 'string', 'max:255'],
        ]);

        UserDeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->where('expo_push_token', $validated['expo_push_token'])
            ->delete();

        return response()->json([
            'message' => 'Device push token removed.',
        ]);
    }
}