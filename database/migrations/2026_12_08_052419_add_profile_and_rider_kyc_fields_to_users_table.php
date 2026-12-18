<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Basic editable rider profile
            $table->string('phone', 25)->nullable()->after('email');
            $table->string('address', 255)->nullable()->after('phone');
            $table->text('bio')->nullable()->after('address');
            $table->string('avatar_path', 255)->nullable()->after('bio');

            // Rider identity verification (private disk KYC)
            $table->string('rider_verification_status', 20)->default('none')->index()->after('avatar_path');
            $table->string('gov_id_type', 50)->nullable()->after('rider_verification_status');
            $table->string('gov_id_front_path', 255)->nullable()->after('gov_id_type');
            $table->string('gov_id_back_path', 255)->nullable()->after('gov_id_front_path');
            $table->string('gov_id_selfie_path', 255)->nullable()->after('gov_id_back_path');
            $table->foreignId('rider_verified_by')->nullable()->constrained('users')->nullOnDelete()->after('gov_id_selfie_path');
            $table->timestamp('rider_verified_at')->nullable()->after('rider_verified_by');
            $table->text('rider_rejection_reason')->nullable()->after('rider_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rider_verified_by');
            $table->dropColumn([
                'phone',
                'address',
                'bio',
                'avatar_path',
                'rider_verification_status',
                'gov_id_type',
                'gov_id_front_path',
                'gov_id_back_path',
                'gov_id_selfie_path',
                'rider_verified_at',
                'rider_rejection_reason',
            ]);
        });
    }
};