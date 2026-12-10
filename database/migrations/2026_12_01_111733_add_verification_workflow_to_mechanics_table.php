<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mechanics', function (Blueprint $table) {
            // Tracks the exact stage of the mechanic application
            $table->string('verification_status')->default('pending')->index()->after('is_verified');

            // Tracks which admin verified them (nullOnDelete keeps the mechanic record if the admin account is ever deleted)
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete()->after('verification_status');

            // Exact date and time of approval
            $table->timestamp('verified_at')->nullable()->after('verified_by');

            // Feedback shown to the rider if their mechanic application is rejected
            $table->text('rejection_reason')->nullable()->after('verified_at');

            // Speeds up Rider Mode queries when filtering verified + online mechanics
            $table->index(['is_verified', 'is_available'], 'mechanics_verified_available_idx');
        });

        // Automatically mark already-verified mechanics as 'approved'
        DB::table('mechanics')
            ->where('is_verified', true)
            ->update(['verification_status' => 'approved']);
    }

    public function down(): void
    {
        // Reverses everything cleanly if you ever run `php artisan migrate:rollback`
        Schema::table('mechanics', function (Blueprint $table) {
            $table->dropIndex('mechanics_verified_available_idx');
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['verification_status', 'verified_at', 'rejection_reason']);
        });
    }
};