<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mechanics', function (Blueprint $table) {
            $table->boolean('offers_vulcanizing')->default(false)->after('offers_towing');
            $table->boolean('offers_mobile_rescue')->default(true)->after('offers_vulcanizing');
        });
    }

    public function down(): void
    {
        Schema::table('mechanics', function (Blueprint $table) {
            $table->dropColumn(['offers_vulcanizing', 'offers_mobile_rescue']);
        });
    }
};