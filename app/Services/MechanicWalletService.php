<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\Consultation;
use App\Models\Mechanic;
use App\Models\MechanicWallet;
use App\Models\WalletTopupRequest;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MechanicWalletService
{
    public function getOrCreateWallet(Mechanic $mechanic): MechanicWallet
    {
        return MechanicWallet::firstOrCreate(
            ['mechanic_id' => $mechanic->id],
            ['balance' => 0.00, 'total_topups' => 0.00, 'total_fees_deducted' => 0.00, 'is_frozen' => false]
        );
    }

    /**
     * Grants one-time launch bonus when a mechanic is first approved in God Mode.
     */
    public function grantStarterBonusIfEligible(Mechanic $mechanic, ?int $adminId = null): ?WalletTransaction
    {
        return DB::transaction(function () use ($mechanic, $adminId) {
            $wallet = $this->getOrCreateWallet($mechanic);
            $locked = MechanicWallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $alreadyGranted = WalletTransaction::where('mechanic_wallet_id', $locked->id)
                ->where('type', 'bonus')
                ->exists();

            if ($alreadyGranted) {
                return null;
            }

            $bonus = MechanicWallet::STARTER_BONUS_AMOUNT;
            $newBalance = round((float) $locked->balance + $bonus, 2);

            $locked->update(['balance' => $newBalance]);

            return WalletTransaction::create([
                'mechanic_wallet_id' => $locked->id,
                'type' => 'bonus',
                'amount' => $bonus,
                'balance_after' => $newBalance,
                'reference_type' => 'Mechanic',
                'reference_id' => $mechanic->id,
                'performed_by' => $adminId ?? auth()->id(),
                'notes' => 'Welcome launch starter credits upon KYC approval.',
            ]);
        });
    }

    /**
     * Approves a GCash top-up submission and credits the mechanic's wallet atomically.
     */
    public function approveTopup(WalletTopupRequest $topup, ?int $adminId = null, ?string $notes = null): WalletTransaction
    {
        return DB::transaction(function () use ($topup, $adminId, $notes) {
            $lockedTopup = WalletTopupRequest::whereKey($topup->id)->lockForUpdate()->firstOrFail();

            if ($lockedTopup->status !== 'pending') {
                throw new RuntimeException('This top-up request has already been processed.');
            }

            $wallet = $this->getOrCreateWallet($lockedTopup->mechanic);
            $lockedWallet = MechanicWallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $amount = (float) $lockedTopup->amount;
            $beforeBalance = (float) $lockedWallet->balance;
            $newBalance = round($beforeBalance + $amount, 2);

            $lockedWallet->update([
                'balance' => $newBalance,
                'total_topups' => round((float) $lockedWallet->total_topups + $amount, 2),
            ]);

            $lockedTopup->update([
                'status' => 'approved',
                'reviewed_by' => $adminId ?? auth()->id(),
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            $tx = WalletTransaction::create([
                'mechanic_wallet_id' => $lockedWallet->id,
                'type' => 'topup',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'reference_type' => 'WalletTopupRequest',
                'reference_id' => $lockedTopup->id,
                'performed_by' => $adminId ?? auth()->id(),
                'notes' => $notes ?? "GCash Top-Up verified (Ref: {$lockedTopup->gcash_reference_no})",
            ]);

            AdminAuditLog::record(
                action: 'wallet.topup_approved',
                target: $lockedTopup,
                before: ['status' => 'pending', 'wallet_balance' => $beforeBalance],
                after: ['status' => 'approved', 'wallet_balance' => $newBalance, 'amount' => $amount],
                notes: $notes,
                adminId: $adminId
            );

            return $tx;
        });
    }

    /**
     * Deducts the platform fee (default 10%) when a consultation completes.
     * Idempotent: will never double-charge the same consultation.
     */
    public function deductConsultationCommission(Consultation $consultation): ?WalletTransaction
    {
        if (!$consultation->mechanic_id) {
            return null;
        }

        return DB::transaction(function () use ($consultation) {
            $mechanic = Mechanic::findOrFail($consultation->mechanic_id);
            $wallet = $this->getOrCreateWallet($mechanic);
            $lockedWallet = MechanicWallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $alreadyCharged = WalletTransaction::where('mechanic_wallet_id', $lockedWallet->id)
                ->where('type', 'commission_deduction')
                ->where('reference_type', 'Consultation')
                ->where('reference_id', $consultation->id)
                ->exists();

            if ($alreadyCharged) {
                return null;
            }

            $baseFee = (float) ($consultation->agreed_diagnostic_fee ?? $mechanic->diagnostic_fee_base ?? 0);
            if ($baseFee <= 0) {
                return null;
            }

            $commission = round($baseFee * MechanicWallet::DEFAULT_COMMISSION_RATE, 2);
            $newBalance = round((float) $lockedWallet->balance - $commission, 2);

            $lockedWallet->update([
                'balance' => $newBalance,
                'total_fees_deducted' => round((float) $lockedWallet->total_fees_deducted + $commission, 2),
            ]);

            // Auto-set mechanic offline if balance drops below minimum threshold
            if ($newBalance < MechanicWallet::MIN_ONLINE_BALANCE && $mechanic->is_available) {
                $mechanic->update(['is_available' => false]);
            }

            return WalletTransaction::create([
                'mechanic_wallet_id' => $lockedWallet->id,
                'type' => 'commission_deduction',
                'amount' => -$commission,
                'balance_after' => $newBalance,
                'reference_type' => 'Consultation',
                'reference_id' => $consultation->id,
                'notes' => "10% platform fee for Consultation #{$consultation->id} (Base fee: ₱" . number_format($baseFee, 2) . ")",
            ]);
        });
    }
    /**
     * Manual God Mode wallet adjustment (bonus, refund, or admin_adjustment) with audit trail.
     */
    public function adminAdjustBalance(
        Mechanic $mechanic,
        float $signedAmount,
        string $type = 'admin_adjustment',
        ?string $notes = null,
        ?int $adminId = null
    ): WalletTransaction {
        if (abs($signedAmount) < 0.01) {
            throw new RuntimeException('Adjustment amount cannot be zero.');
        }

        if (!in_array($type, ['bonus', 'refund', 'admin_adjustment'], true)) {
            throw new RuntimeException('Invalid wallet adjustment type.');
        }

        return DB::transaction(function () use ($mechanic, $signedAmount, $type, $notes, $adminId) {
            $wallet = $this->getOrCreateWallet($mechanic);
            $lockedWallet = MechanicWallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $beforeBalance = (float) $lockedWallet->balance;
            $delta = round($signedAmount, 2);
            $newBalance = round($beforeBalance + $delta, 2);

            $lockedWallet->update(['balance' => $newBalance]);

            if ($newBalance < MechanicWallet::MIN_ONLINE_BALANCE && $mechanic->is_available) {
                $mechanic->update(['is_available' => false]);
            }

            $actorId = $adminId ?? auth()->id();

            $tx = WalletTransaction::create([
                'mechanic_wallet_id' => $lockedWallet->id,
                'type' => $type,
                'amount' => $delta,
                'balance_after' => $newBalance,
                'reference_type' => 'Mechanic',
                'reference_id' => $mechanic->id,
                'performed_by' => $actorId,
                'notes' => $notes ?: 'Manual God Mode wallet adjustment.',
            ]);

            AdminAuditLog::record(
                action: 'wallet.admin_adjusted',
                target: $lockedWallet,
                before: ['balance' => $beforeBalance],
                after: ['balance' => $newBalance, 'delta' => $delta, 'type' => $type],
                notes: $notes,
                adminId: $actorId
            );

            return $tx;
        });
    }

    /**
     * Freezes or unfreezes a mechanic's wallet; freezing forces the mechanic offline immediately.
     */
    public function setWalletFrozen(
        Mechanic $mechanic,
        bool $frozen,
        ?string $reason = null,
        ?int $adminId = null
    ): MechanicWallet {
        return DB::transaction(function () use ($mechanic, $frozen, $reason, $adminId) {
            $wallet = $this->getOrCreateWallet($mechanic);
            $lockedWallet = MechanicWallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $beforeFrozen = (bool) $lockedWallet->is_frozen;
            $lockedWallet->update(['is_frozen' => $frozen]);

            if ($frozen && $mechanic->is_available) {
                $mechanic->update(['is_available' => false]);
            }

            AdminAuditLog::record(
                action: $frozen ? 'wallet.frozen' : 'wallet.unfrozen',
                target: $lockedWallet,
                before: ['is_frozen' => $beforeFrozen],
                after: ['is_frozen' => $frozen],
                notes: $reason,
                adminId: $adminId ?? auth()->id()
            );

            return $lockedWallet->fresh();
        });
    }
}