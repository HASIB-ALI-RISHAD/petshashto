<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create normalized Appointments and Split Invoices tables (MariaDB 10.4 basic InnoDB SQL).
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('booking_code', 30)->unique();
            $table->foreignId('pet_id')->constrained('pets')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vet_id')->constrained('users')->restrictOnDelete();
            $table->string('consult_mode', 20);
            $table->string('visit_reason', 100)->default('Sudden Illness');
            $table->date('appointment_date');
            $table->string('time_window', 60);
            $table->text('symptoms');
            $table->string('triage_level', 20)->default('ROUTINE');
            $table->text('ai_triage_json')->nullable();
            $table->string('online_meeting_link', 255)->nullable();
            $table->string('status', 20)->default('confirmed');
            $table->string('cancellation_reason', 255)->nullable();
            $table->string('cancelled_by_role', 20)->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('review_text')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['vet_id', 'appointment_date', 'time_window', 'status'], 'appointments_slot_capacity_idx');
            $table->index(['owner_id', 'appointment_date'], 'appointments_owner_date_idx');
            $table->index(['pet_id', 'appointment_date'], 'appointments_pet_date_idx');
            $table->index(['vet_id', 'rating'], 'appointments_vet_rating_idx');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 40)->unique();
            $table->foreignId('appointment_id')->unique()->constrained('appointments')->restrictOnDelete();
            $table->unsignedInteger('booking_deposit')->default(100);
            $table->string('promo_code_snapshot', 40)->nullable();
            $table->unsignedInteger('promo_discount')->default(0);
            $table->unsignedInteger('vet_fee');
            $table->unsignedInteger('online_paid_amount');
            $table->unsignedInteger('due_at_visit_amount');
            $table->string('payment_method', 40);
            $table->string('payment_status', 20)->default('paid');
            $table->dateTime('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['payment_status', 'created_at'], 'invoices_status_created_idx');
        });
    }

    /**
     * Reverse the migrations in dependency-safe order.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('appointments');
    }
};
