<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            if (!Schema::hasColumn('sellers', 'seller_type')) {
                // Default to partner_shop so legacy shop seeders/tests remain valid;
                // personal rider sellers explicitly set seller_type = 'personal'.
                $table->string('seller_type', 30)->default('partner_shop')->after('user_id');
            }
            if (!Schema::hasColumn('sellers', 'verification_status')) {
                $table->string('verification_status', 30)->default('none')->after('is_verified');
            }
            if (!Schema::hasColumn('sellers', 'verified_by')) {
                $table->foreignId('verified_by')
                    ->nullable()
                    ->after('verification_status')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('sellers', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
            if (!Schema::hasColumn('sellers', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('verified_at');
            }
        });

        // Backfill existing sellers cleanly
        DB::table('sellers')
            ->where('is_verified', true)
            ->update([
                'seller_type' => 'partner_shop',
                'verification_status' => 'approved',
                'verified_at' => now(),
            ]);

        DB::table('sellers')
            ->where('is_verified', false)
            ->where('verification_status', 'none')
            ->update([
                'seller_type' => 'partner_shop',
                'verification_status' => 'pending',
            ]);
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            if (Schema::hasColumn('sellers', 'verified_by')) {
                $table->dropConstrainedForeignId('verified_by');
            }
            $dropCols = array_values(array_filter([
                Schema::hasColumn('sellers', 'seller_type') ? 'seller_type' : null,
                Schema::hasColumn('sellers', 'verification_status') ? 'verification_status' : null,
                Schema::hasColumn('sellers', 'verified_at') ? 'verified_at' : null,
                Schema::hasColumn('sellers', 'rejection_reason') ? 'rejection_reason' : null,
            ]));
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};