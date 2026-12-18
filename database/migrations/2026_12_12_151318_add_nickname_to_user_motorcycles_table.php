<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_motorcycles', function (Blueprint $table) {
            $table->string('nickname', 60)->nullable()->after('model');
        });
    }

    public function down(): void
    {
        Schema::table('user_motorcycles', function (Blueprint $table) {
            $table->dropColumn('nickname');
        });
    }
};