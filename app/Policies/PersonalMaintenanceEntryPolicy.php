<?php

namespace App\Policies;

use App\Models\PersonalMaintenanceEntry;
use App\Models\User;

class PersonalMaintenanceEntryPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(
        User $user,
        PersonalMaintenanceEntry $personalMaintenanceEntry
    ): bool {
        return $personalMaintenanceEntry->user_id === $user->id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(
        User $user,
        PersonalMaintenanceEntry $personalMaintenanceEntry
    ): bool {
        return $personalMaintenanceEntry->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(
        User $user,
        PersonalMaintenanceEntry $personalMaintenanceEntry
    ): bool {
        return $personalMaintenanceEntry->user_id === $user->id;
    }

    /**
     * Personal entries cannot be restored through the API.
     */
    public function restore(
        User $user,
        PersonalMaintenanceEntry $personalMaintenanceEntry
    ): bool {
        return false;
    }

    /**
     * Permanent deletion is not allowed through the API.
     */
    public function forceDelete(
        User $user,
        PersonalMaintenanceEntry $personalMaintenanceEntry
    ): bool {
        return false;
    }
}
