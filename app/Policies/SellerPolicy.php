<?php

namespace App\Policies;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SellerPolicy
{
    public function create(User $user): Response
    {
        $existing = $user->seller;

        if (!$existing) {
            return Response::allow();
        }

        // Personal casual sellers can upgrade into a Partner Motor Shop,
        // and rejected partner shop applicants can re-submit.
        if (
            $existing->isPersonalSeller()
            || $existing->verification_status === Seller::VERIFICATION_REJECTED
        ) {
            return Response::allow();
        }

        return Response::deny('You already have a seller profile.');
    }

    public function update(User $user, Seller $seller): bool
    {
        return (int) $seller->user_id === (int) $user->id;
    }

    public function delete(User $user, Seller $seller): bool
    {
        return (int) $seller->user_id === (int) $user->id || $user->isAdmin();
    }

    public function verify(User $user, Seller $seller): bool
    {
        return $user->isAdmin();
    }
}