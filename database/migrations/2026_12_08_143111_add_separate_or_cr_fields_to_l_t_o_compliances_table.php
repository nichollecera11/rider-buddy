<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('l_t_o_compliances', function (Blueprint $table) {
            $table->string('mv_file_number', 30)->nullable()->after('user_motorcycle_id')->index();
            $table->string('cr_number', 50)->nullable()->after('mv_file_number');
            $table->string('or_number', 50)->nullable()->after('cr_number');
            $table->date('or_date')->nullable()->after('or_number');
            $table->string('lto_field_office', 120)->nullable()->after('or_date');
            $table->string('cr_file_path')->nullable()->after('file_path');
            $table->string('or_file_path')->nullable()->after('cr_file_path');
        });
    }
    public function down(): void
    {
        Schema::table('l_t_o_compliances', function (Blueprint $table) {
            $table->dropIndex(['mv_file_number']);
            $table->dropColumn([
                'mv_file_number',
                'cr_number',
                'or_number',
                'or_date',
                'lto_field_office',
                'cr_file_path',
                'or_file_path',
            ]);
        });
    }

};
