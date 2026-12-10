<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitRiderVerificationRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public static function formatMePayload(User $user): array
    {
        $user->loadMissing(['mechanic', 'seller']);

        $seller = $user->seller;
        $sellerType = $seller?->seller_type ?? 'none';
        $sellerVerificationStatus = $seller?->verification_status ?? 'none';

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $user->address,
            'bio' => $user->bio,
            'avatar_url' => $user->avatarUrl(),
            'role' => $user->role,
            'is_active' => (bool) $user->is_active,
            'capabilities' => [
                'is_admin' => $user->isAdmin(),
                'has_completed_profile' => $user->hasCompletedBasicProfile(),
                'is_verified_rider' => $user->isVerifiedRider(),
                'rider_verification_status' => $user->riderVerificationStatus(),
                'can_post_marketplace_listing' => $user->canPostMarketplaceListing(),
                'has_mechanic_profile' => $user->hasMechanicProfile(),
                'can_use_mechanic_mode' => $user->canUseMechanicMode(),
                'mechanic_verification_status' => $user->mechanicVerificationStatus(),
                'has_seller_profile' => $user->isSeller(),
                'is_verified_seller' => (bool) $seller?->is_verified,
                'seller_type' => $sellerType, // none | personal | partner_shop
                'seller_verification_status' => $sellerVerificationStatus, // none | pending | approved | rejected
                'is_official_partner_shop' => (bool) ($seller?->isApprovedPartnerShop() ?? false),
                'can_apply_partner_shop' => $seller === null
                    || $seller->isPersonalSeller()
                    || $sellerVerificationStatus === \App\Models\Seller::VERIFICATION_REJECTED,
            ],
            'rider_verification' => [
                'status' => $user->riderVerificationStatus(),
                'gov_id_type' => $user->gov_id_type,
                'verified_at' => $user->rider_verified_at?->toISOString(),
                'rejection_reason' => $user->rider_rejection_reason,
                'has_submitted_documents' => filled($user->gov_id_front_path)
                    && filled($user->gov_id_back_path)
                    && filled($user->gov_id_selfie_path),
            ],
            'mechanic_profile' => $user->mechanic ? [
                'id' => $user->mechanic->id,
                'shop_name' => $user->mechanic->shop_name,
                'is_available' => (bool) $user->mechanic->is_available,
                'is_verified' => (bool) $user->mechanic->is_verified,
                'verification_status' => $user->mechanicVerificationStatus(),
                'rejection_reason' => $user->mechanic->rejection_reason,
            ] : null,
            'seller_profile' => $seller ? [
                'id' => $seller->id,
                'seller_type' => $sellerType,
                'shop_name' => $seller->shop_name,
                'address' => $seller->address,
                'contact_number' => $seller->contact_number,
                'is_verified' => (bool) $seller->is_verified,
                'is_official_store' => (bool) $seller->is_official_store,
                'verification_status' => $sellerVerificationStatus,
                'rejection_reason' => $seller->rejection_reason,
            ] : null,
        ];
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $fields = $request->validated();
        $oldAvatarPath = $user->avatar_path;
        $newAvatarPath = null;

        try {
            if ($request->hasFile('avatar')) {
                $newAvatarPath = $request->file('avatar')->store("avatars/{$user->id}", 'public');
            }

            DB::transaction(function () use ($user, $fields, $request, $newAvatarPath) {
                $updates = [];

                foreach (['name', 'phone', 'address', 'bio'] as $attr) {
                    if (array_key_exists($attr, $fields)) {
                        $updates[$attr] = $fields[$attr];
                    }
                }

                if ($newAvatarPath !== null) {
                    $user->avatar_path = $newAvatarPath;
                } elseif ($request->boolean('remove_avatar')) {
                    $user->avatar_path = null;
                }

                if (!empty($updates)) {
                    $user->fill($updates);
                }

                $user->save();
            });

            // Clean up old avatar only after DB commit succeeds
            if ($oldAvatarPath && ($newAvatarPath !== null || $request->boolean('remove_avatar'))) {
                Storage::disk('public')->delete($oldAvatarPath);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Profile updated successfully.',
                'data' => self::formatMePayload($user->fresh()),
            ], 200);
        } catch (Exception $e) {
            if ($newAvatarPath) {
                Storage::disk('public')->delete($newAvatarPath);
            }

            Log::error('Profile Update Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Could not update your profile right now.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function submitVerification(SubmitRiderVerificationRequest $request)
    {
        $user = $request->user();
        $currentStatus = $user->riderVerificationStatus();

        if ($currentStatus === 'approved') {
            return response()->json([
                'message' => 'Your rider profile is already verified.',
            ], 409);
        }

        if ($currentStatus === 'pending') {
            return response()->json([
                'message' => 'Your ID verification is already under review.',
            ], 409);
        }

        $fields = $request->validated();
        $oldPaths = array_filter([
            $user->gov_id_front_path,
            $user->gov_id_back_path,
            $user->gov_id_selfie_path,
        ]);

        $storedPaths = [];

        try {
            $dir = "kyc/riders/{$user->id}";
            $storedPaths['front'] = $request->file('gov_id_front')->store($dir, 'private');
            $storedPaths['back'] = $request->file('gov_id_back')->store($dir, 'private');
            $storedPaths['selfie'] = $request->file('selfie_with_id')->store($dir, 'private');

            DB::transaction(function () use ($user, $fields, $storedPaths) {
                if (!empty($fields['phone'])) {
                    $user->phone = $fields['phone'];
                }
                if (!empty($fields['address'])) {
                    $user->address = $fields['address'];
                }

                $user->gov_id_type = $fields['gov_id_type'];
                $user->gov_id_front_path = $storedPaths['front'];
                $user->gov_id_back_path = $storedPaths['back'];
                $user->gov_id_selfie_path = $storedPaths['selfie'];
                $user->rider_verification_status = 'pending';
                $user->rider_rejection_reason = null;
                $user->rider_verified_by = null;
                $user->rider_verified_at = null;
                $user->save();
            });

            foreach ($oldPaths as $path) {
                Storage::disk('private')->delete($path);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'ID verification submitted! Our team will review your documents shortly.',
                'data' => self::formatMePayload($user->fresh()),
            ], 200);
        } catch (Exception $e) {
            foreach ($storedPaths as $path) {
                Storage::disk('private')->delete($path);
            }

            Log::error('Rider KYC Submission Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Could not submit your verification documents right now.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }
}