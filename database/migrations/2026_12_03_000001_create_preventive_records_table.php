<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create normalized Preventive Records table (MariaDB 10.4 basic InnoDB SQL).
     */
    public function up(): void
    {
        Schema::create('preventive_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pet_id')->constrained('pets')->cascadeOnDelete();
            $table->foreignId('vet_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('item_name', 120);
            $table->string('care_type', 20)->default('Vaccine');
            $table->date('administered_date');
            $table->date('next_due_date');
            $table->string('batch_no', 60)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['pet_id', 'administered_date'], 'preventive_records_pet_admin_idx');
            $table->index(['pet_id', 'next_due_date'], 'preventive_records_pet_due_idx');
        });
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        Schema::dropIfExists('preventive_records');
    }
};
