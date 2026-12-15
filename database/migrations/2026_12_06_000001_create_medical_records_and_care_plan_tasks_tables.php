<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create Medical Records (Digital Rx & SOAP) and normalized Care Plan Tasks tables (MariaDB 10.4 basic InnoDB SQL).
     */
    public function up(): void
    {
        Schema::create('medical_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->unique()->constrained('appointments')->restrictOnDelete();
            $table->foreignId('pet_id')->constrained('pets')->restrictOnDelete();
            $table->foreignId('vet_id')->constrained('users')->restrictOnDelete();
            $table->decimal('recorded_weight_kg', 5, 2)->nullable();
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->text('shorthand_notes')->nullable();
            $table->text('soap_subjective');
            $table->text('soap_objective');
            $table->text('soap_assessment');
            $table->text('soap_plan');
            $table->text('safety_warnings')->nullable();
            $table->text('rx_items')->nullable();
            $table->unsignedTinyInteger('care_plan_days')->default(5);
            $table->text('care_plan_diet')->nullable();
            $table->text('care_plan_red_flags')->nullable();
            $table->string('ai_source', 20)->nullable();
            $table->date('follow_up_date')->nullable();
            $table->dateTime('vet_signed_at');
            $table->dateTime('amended_at')->nullable();
            $table->timestamps();

            $table->index(['pet_id', 'vet_signed_at'], 'medical_records_pet_signed_idx');
            $table->index(['pet_id', 'follow_up_date'], 'medical_records_pet_followup_idx');
        });

        Schema::create('care_plan_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_record_id')->constrained('medical_records')->cascadeOnDelete();
            $table->string('time_of_day', 20);
            $table->string('task_text', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['medical_record_id', 'sort_order'], 'care_plan_tasks_record_order_idx');
        });
    }

    /**
     * Reverse the migrations in dependency-safe order.
     */
    public function down(): void
    {
        Schema::dropIfExists('care_plan_tasks');
        Schema::dropIfExists('medical_records');
    }
};
