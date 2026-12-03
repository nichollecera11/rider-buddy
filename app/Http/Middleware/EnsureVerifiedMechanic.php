<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedMechanic
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $user->loadMissing('mechanic');

        if (!$user->hasMechanicProfile()) {
            return response()->json([
                'status' => 'error',
                'error_code' => 'MECHANIC_PROFILE_REQUIRED',
                'message' => 'Unauthorized, You are not eligible to use Mechanic Mode.',
            ], 403);
        }

        if (!$user->canUseMechanicMode()) {
            return response()->json([
                'status' => 'error',
                'error_code' => 'MECHANIC_NOT_VERIFIED',
                'verification_status' => $user->mechanicVerificationStatus(),
                'message' => 'Unauthorized, You are not eligible to use Mechanic Mode.',
            ], 403);
        }

        return $next($request);
    }
}