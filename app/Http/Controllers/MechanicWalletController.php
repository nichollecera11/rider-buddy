<?php

namespace App\Http\Controllers;

use App\Models\MechanicWallet;
use App\Models\WalletTopupRequest;
use App\Services\MechanicWalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MechanicWalletController extends Controller
{
    public function __construct(
        private readonly MechanicWalletService $walletService
    ) {}

    /**
     * GET /api/mechanic/wallet
     * Returns current wallet balance, thresholds, recent ledger, and GCash top-up history.
     */
    public function show(Request $request)
    {
        $mechanic = $request->user()->mechanic;
        $wallet = $this->walletService->getOrCreateWallet($mechanic);

        $transactions = $wallet->transactions()
            ->limit(30)
            ->get([
                'id',
                'type',
                'amount',
                'balance_after',
                'reference_type',
                'reference_id',
                'notes',
                'created_at',
            ]);

        $topupRequests = $mechanic->topupRequests()
            ->limit(20)
            ->get([
                'id',
                'amount',
                'gcash_reference_no',
                'status',
                'rejection_reason',
                'reviewed_at',
                'created_at',
            ]);

        return response()->json([
            'status' => 'success',
            'data' => [
                'wallet' => [
                    'balance' => (float) $wallet->balance,
                    'total_topups' => (float) $wallet->total_topups,
                    'total_fees_deducted' => (float) $wallet->total_fees_deducted,
                    'is_frozen' => (bool) $wallet->is_frozen,
                    'can_go_online' => $wallet->hasSufficientBalance(),
                    'min_online_balance' => MechanicWallet::MIN_ONLINE_BALANCE,
                    'commission_rate' => MechanicWallet::DEFAULT_COMMISSION_RATE,
                ],
                'transactions' => $transactions,
                'topup_requests' => $topupRequests,
            ],
        ], 200);
    }

    /**
     * POST /api/mechanic/wallet/topup
     * Submits a GCash top-up receipt (stored on private disk) for God Mode verification.
     */
    public function submitTopup(Request $request)
    {
        $request->merge([
            'gcash_reference_no' => strtoupper(trim((string) $request->input('gcash_reference_no'))),
        ]);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:50', 'max:50000'],
            'gcash_reference_no' => ['required', 'string', 'min:6', 'max:64', 'unique:wallet_topup_requests,gcash_reference_no'],
            'receipt_image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $mechanic = $request->user()->mechanic;
        $receiptPath = $request->file('receipt_image')->store("wallet-topups/{$mechanic->id}", 'private');

        try {
            $topup = WalletTopupRequest::create([
                'mechanic_id' => $mechanic->id,
                'amount' => round((float) $validated['amount'], 2),
                'gcash_reference_no' => $validated['gcash_reference_no'],
                'receipt_image_path' => $receiptPath,
                'status' => 'pending',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'GCash top-up submitted. Credits will appear once verified by admin.',
                'data' => $topup->only([
                    'id',
                    'amount',
                    'gcash_reference_no',
                    'status',
                    'created_at',
                ]),
            ], 201);
        } catch (Throwable $e) {
            Storage::disk('private')->delete($receiptPath);
            throw $e;
        }
    }
}