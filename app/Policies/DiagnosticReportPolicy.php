<?php

namespace App\Policies;

use App\Models\DiagnosticReport;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DiagnosticReportPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, DiagnosticReport $diagnosticReport): bool
    {
        // Riders can always view reports for their own consultations.
        if ($diagnosticReport->consultation->user_id === $user->id) {
            return true;
        }

        // Mechanic-side access requires an eligible Mechanic Mode account.
        $mechanic = $user->mechanic;

        return $user->canUseMechanicMode()
            && $mechanic !== null
            && $diagnosticReport->mechanic_id === $mechanic->id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, DiagnosticReport $diagnosticReport): bool
    {
        $mechanic = $user->mechanic;
        $reportMechanic = $diagnosticReport->mechanic;

        return $user->canUseMechanicMode()
            && $mechanic !== null
            && $reportMechanic !== null
            && $reportMechanic->id === $mechanic->id
            && $diagnosticReport->status === 'draft';
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, DiagnosticReport $diagnosticReport): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, DiagnosticReport $diagnosticReport): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, DiagnosticReport $diagnosticReport): bool
    {
        return false;
    }
}
