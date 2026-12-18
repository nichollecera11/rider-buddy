<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32); // 'consultation' | 'marketplace'
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('sellers')->nullOnDelete();
            $table->foreignId('part_id')->nullable()->constrained('parts')->nullOnDelete();
            $table->foreignId('rider_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('counterpart_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_message_preview', 160)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->index(['rider_id', 'last_message_at']);
            $table->index(['counterpart_user_id', 'last_message_at']);
            $table->index(['type', 'consultation_id']);
            $table->index(['type', 'rider_id', 'seller_id', 'part_id'], 'conv_marketplace_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};