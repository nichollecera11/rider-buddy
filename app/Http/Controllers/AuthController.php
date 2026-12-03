<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;


class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $fields = $request->validated();

        try {
            // Only name, email and password are ever read from the request,
            // so nobody can register themselves as an admin.
            $user = User::create([
                'name' => $fields['name'],
                'email' => $fields['email'],
                'password' => bcrypt($fields['password']),
            ]);

            $token = $user->createToken('riderbuddytoken')->plainTextToken;

            return response()->json([
                // refresh() loads the database defaults (role, is_active, ...) so the shape matches login
                'user' => $user->refresh(),
                'token' => $token,
            ], 201);

        } catch (Exception $e) {
            Log::error("Register Error: " . $e->getMessage());
            return response()->json([
                'message' => 'Registration failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error'
            ], 500);
        }
    }

    public function login(LoginRequest $request)
    {
        $fields = $request->validated();

        $user = User::where('email', $fields['email'])->first();

        // Same message for "no such email" and "wrong password"
        if (!$user || !Hash::check($fields['password'], $user->password)) {
            return response()->json(['message' => 'Invalid email or password'], 401);
        }

        // Checked AFTER the password, so banned status is never revealed to someone who doesn't know it
        if ($user->is_banned) {
            return response()->json(['message' => 'Your account has been banned.'], 403);
        }

        $token = $user->createToken('riderbuddytoken')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token], 200);
    }

    // The route already pointed here, but this method did not exist
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully'], 200);
    }
    public function me(Request $request)
    {
        $user = $request->user()->load(['mechanic', 'seller']);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'capabilities' => [
                    'is_admin' => $user->isAdmin(),
                    'has_mechanic_profile' => $user->hasMechanicProfile(),
                    'can_use_mechanic_mode' => $user->canUseMechanicMode(),
                    'mechanic_verification_status' => $user->mechanicVerificationStatus(), // none | pending | approved | rejected
                    'has_seller_profile' => $user->isSeller(),
                    'is_verified_seller' => (bool) $user->seller?->is_verified,
                ],
                'mechanic_profile' => $user->mechanic ? [
                    'id' => $user->mechanic->id,
                    'shop_name' => $user->mechanic->shop_name,
                    'is_available' => (bool) $user->mechanic->is_available,
                    'is_verified' => (bool) $user->mechanic->is_verified,
                    'verification_status' => $user->mechanicVerificationStatus(),
                    'rejection_reason' => $user->mechanic->rejection_reason,
                ] : null,
            ],
        ], 200);
    }
}