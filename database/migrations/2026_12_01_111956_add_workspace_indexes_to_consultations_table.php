<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            // Fast lookup for Rider Mode inbox (my bike's consultations by status)
            $table->index(['user_id', 'status'], 'consultations_rider_status_idx');

            // Fast lookup for Mechanic Mode inbox (customer jobs assigned to me by status)
            $table->index(['mechanic_id', 'status'], 'consultations_mechanic_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->dropIndex('consultations_rider_status_idx');
            $table->dropIndex('consultations_mechanic_status_idx');
        });
    }
};