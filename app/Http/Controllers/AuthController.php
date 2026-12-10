<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Models\User;
use App\Services\AuthOtpService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, AuthOtpService $otpService)
    {
        $fields = $request->validated();

        $otpService->assertVerificationToken(
            'email',
            $fields['email'],
            'register',
            $fields['email_verification_token']
        );

        try {
            [$user, $token] = DB::transaction(function () use ($fields) {
                $user = User::create([
                    'name' => $fields['name'],
                    'email' => $fields['email'],
                    'password' => bcrypt($fields['password']),
                ]);

                $user->forceFill([
                    'email_verified_at' => now(),
                ])->save();

                $token = $user->createToken('riderbuddytoken')->plainTextToken;

                return [$user->refresh(), $token];
            });

            $otpService->forgetVerificationToken('email', $fields['email'], 'register');

            return response()->json([
                'user' => $user,
                'token' => $token,
            ], 201);
        } catch (Exception $e) {
            Log::error('Register Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Registration failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function login(LoginRequest $request)
    {
        $fields = $request->validated();

        $user = User::where('email', $fields['email'])->first();

        if (!$user || !Hash::check($fields['password'], $user->password)) {
            return response()->json(['message' => 'Invalid email or password'], 401);
        }

        if ($user->is_banned) {
            return response()->json(['message' => 'Your account has been banned.'], 403);
        }

        $token = $user->createToken('riderbuddytoken')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully'], 200);
    }

    public function me(Request $request)
    {
        return response()->json([
            'status' => 'success',
            'data' => ProfileController::formatMePayload($request->user()),
        ], 200);
    }

    public function updatePassword(UpdatePasswordRequest $request)
    {
        $user = $request->user();
        $fields = $request->validated();

        try {
            $user->forceFill([
                'password' => Hash::make($fields['password']),
            ])->save();

            $revokedSessions = 0;

            if ($request->boolean('logout_other_devices', false)) {
                $currentToken = $user->currentAccessToken();

                if ($currentToken && isset($currentToken->id)) {
                    $revokedSessions = $user->tokens()
                        ->where('id', '!=', $currentToken->id)
                        ->delete();
                }
            }

            return response()->json([
                'message' => $revokedSessions > 0
                    ? "Password updated and {$revokedSessions} other session(s) signed out."
                    : 'Password updated successfully.',
                'data' => [
                    'revoked_sessions' => $revokedSessions,
                ],
            ], 200);
        } catch (Exception $e) {
            Log::error('Update Password Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Could not update password right now.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function logoutOtherDevices(Request $request)
    {
        $user = $request->user();
        $currentToken = $user->currentAccessToken();

        $revokedSessions = 0;
        if ($currentToken && isset($currentToken->id)) {
            $revokedSessions = $user->tokens()
                ->where('id', '!=', $currentToken->id)
                ->delete();
        }

        return response()->json([
            'message' => $revokedSessions > 0
                ? "Signed out of {$revokedSessions} other device(s)."
                : 'No other active sessions found.',
            'data' => [
                'revoked_sessions' => $revokedSessions,
            ],
        ], 200);
    }
}