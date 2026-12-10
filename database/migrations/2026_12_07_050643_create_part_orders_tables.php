<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('sellers')->cascadeOnDelete();
            $table->foreignId('user_motorcycle_id')->nullable()->constrained('user_motorcycles')->nullOnDelete();
            $table->string('fulfillment_type', 30)->default('pickup'); // pickup | mechanic_install
            $table->string('status', 30)->default('pending'); // pending | confirmed | ready | completed | cancelled
            $table->decimal('subtotal', 10, 2);
            $table->decimal('platform_commission_rate', 5, 2)->default(5.00);
            $table->decimal('platform_commission_amount', 10, 2)->default(0.00);
            $table->decimal('total_amount', 10, 2);
            $table->text('notes')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['seller_id', 'status']);
        });

        Schema::create('part_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_order_id')->constrained('part_orders')->cascadeOnDelete();
            $table->foreignId('part_id')->nullable()->constrained('parts')->nullOnDelete();
            $table->string('part_name_snapshot');
            $table->decimal('unit_price', 10, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('line_total', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_order_items');
        Schema::dropIfExists('part_orders');
    }
};