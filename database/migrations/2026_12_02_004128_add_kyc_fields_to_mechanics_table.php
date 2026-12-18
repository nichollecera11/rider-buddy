<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mechanics', function (Blueprint $table) {
            $table->string('gov_id_type')->nullable()->after('verification_status');
            $table->timestamp('phone_verified_at')->nullable()->after('gov_id_type');
        });
    }

    public function down(): void
    {
        Schema::table('mechanics', function (Blueprint $table) {
            $table->dropColumn(['gov_id_type', 'phone_verified_at']);
        });
    }
};