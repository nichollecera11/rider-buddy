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
use App\Http\Requests\ResetPasswordRequest;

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

    public function resetPassword(ResetPasswordRequest $request, AuthOtpService $otpService)
    {
        $fields = $request->validated();

        // Runs outside try/catch so invalid/expired tokens return 422 cleanly
        $otpService->assertVerificationToken(
            'email',
            $fields['email'],
            'reset_password',
            $fields['reset_token'],
            'reset_token'
        );

        $user = User::where('email', $fields['email'])->first();

        if (!$user) {
            return response()->json([
                'message' => 'No account found with this email address.',
            ], 404);
        }

        if ($user->is_banned) {
            return response()->json([
                'message' => 'Your account has been banned.',
            ], 403);
        }

        try {
            $user->forceFill([
                'password' => Hash::make($fields['password']),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            // Sign out all existing sessions so old devices cannot stay logged in
            $user->tokens()->delete();

            $otpService->forgetVerificationToken('email', $fields['email'], 'reset_password');

            return response()->json([
                'status' => 'success',
                'message' => 'Your password has been reset. You can now sign in with your new password.',
            ], 200);
        } catch (Exception $e) {
            Log::error('Reset Password Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Could not reset password right now.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }
}