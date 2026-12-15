<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            // Allow motorcycle listings without forcing a spare-parts category
            $table->unsignedBigInteger('category_id')->nullable()->change();

            $table->string('listing_type', 20)->default('part')->index();
            $table->unsignedSmallInteger('year_model')->nullable();
            $table->unsignedInteger('odometer_km')->nullable();
            $table->unsignedSmallInteger('engine_cc')->nullable();
            $table->string('transmission', 20)->nullable();
            $table->string('papers_status', 30)->nullable();
            $table->foreignId('user_motorcycle_id')
                ->nullable()
                ->constrained('user_motorcycles')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_motorcycle_id');
            $table->dropIndex(['listing_type']);
            $table->dropColumn([
                'listing_type',
                'year_model',
                'odometer_km',
                'engine_cc',
                'transmission',
                'papers_status',
            ]);
        });
    }
};