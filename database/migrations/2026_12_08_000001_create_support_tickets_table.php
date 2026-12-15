<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('ticket_code', 30)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->string('category', 60);
            $table->string('subject', 150);
            $table->text('message');
            $table->text('admin_resolution_note')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamps();

            $table->index(['status', 'created_at'], 'idx_support_tickets_status_created');
            $table->index(['user_id', 'created_at'], 'idx_support_tickets_user_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
