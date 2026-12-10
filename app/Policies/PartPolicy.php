<?php

namespace App\Policies;

use App\Models\Part;
use App\Models\User;

class PartPolicy
{
    public function update(User $user, Part $part): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $seller = $user->seller;

        return $seller !== null && (int) $part->seller_id === (int) $seller->id;
    }

    public function delete(User $user, Part $part): bool
    {
        return $this->update($user, $part);
    }
}