<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_compatibilities', function (Blueprint $table) {$table->id();
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();$table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('model_keyword', 100)->nullable();$table->unsignedSmallInteger('engine_capacity_min')->nullable();
            $table->unsignedSmallInteger('engine_capacity_max')->nullable();$table->timestamps();

            $table->index(['part_id', 'brand_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_compatibilities');
    }
};