<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            if (!Schema::hasColumn('sellers', 'commission_rate')) {
                $table->decimal('commission_rate', 5, 2)->default(5.00)->after('is_official_store');
            }
            if (!Schema::hasColumn('sellers', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('commission_rate');
            }
            if (!Schema::hasColumn('sellers', 'featured_until')) {
                $table->timestamp('featured_until')->nullable()->after('is_featured');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {$columns = array_filter(
                ['commission_rate', 'is_featured', 'featured_until'],
                fn (string $col) => Schema::hasColumn('sellers',$col)
            );
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};