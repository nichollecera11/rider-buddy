
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_maintenance_entries', function (Blueprint $table) {
            $table->id();

            // Record owner
            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            // Motorcycle associated with this entry
            $table->foreignId('user_motorcycle_id')
                ->constrained('user_motorcycles')
                ->restrictOnDelete();

            // Personal maintenance details
            $table->string('service_type')->index();
            $table->text('description')->nullable();
            $table->unsignedInteger('odometer_reading')->nullable();
            $table->date('service_date')->index();
            $table->decimal('cost', 10, 2)->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_maintenance_entries');
    }
};
