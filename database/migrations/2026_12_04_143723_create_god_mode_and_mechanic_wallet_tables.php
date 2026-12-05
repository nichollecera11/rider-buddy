<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Immutable God Mode Audit Trail
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action')->index(); // e.g. mechanic.approved, wallet.topup_approved, consultation.reassigned
            $table->string('target_type');
            $table->unsignedBigInteger('target_id');
            $table->json('payload_before')->nullable();
            $table->json('payload_after')->nullable();
            $table->text('notes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['target_type', 'target_id'], 'audit_target_idx');
            $table->index(['admin_id', 'created_at'], 'audit_admin_created_idx');
        });

        // 2. Mechanic Prepaid Service Credit Wallets
        Schema::create('mechanic_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mechanic_id')->unique()->constrained('mechanics')->cascadeOnDelete();
            $table->decimal('balance', 10, 2)->default(0.00);
            $table->decimal('total_topups', 12, 2)->default(0.00);
            $table->decimal('total_fees_deducted', 12, 2)->default(0.00);
            $table->boolean('is_frozen')->default(false);
            $table->timestamps();
        });

        // 3. Immutable Wallet Ledger (Bonuses, GCash Top-Ups, 10% Job Deductions, Adjustments)
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mechanic_wallet_id')->constrained('mechanic_wallets')->cascadeOnDelete();
            $table->string('type')->index(); // bonus | topup | commission_deduction | refund | admin_adjustment
            $table->decimal('amount', 10, 2); // + for credits, - for deductions
            $table->decimal('balance_after', 10, 2);
            $table->string('reference_type')->nullable(); // Consultation | WalletTopupRequest
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['mechanic_wallet_id', 'created_at'], 'wallet_tx_history_idx');
        });

        // 4. Mechanic GCash Top-Up Submissions (Verified in God Mode)
        Schema::create('wallet_topup_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mechanic_id')->constrained('mechanics')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('gcash_reference_no')->unique();
            $table->string('receipt_image_path');
            $table->string('status')->default('pending')->index(); // pending | approved | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_topup_requests');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('mechanic_wallets');
        Schema::dropIfExists('admin_audit_logs');
    }
};