<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create Promo Codes, Promo Code Redemptions, and link invoices.promo_code_id (MariaDB 10.4 basic InnoDB SQL).
     */
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('discount_type', 20);
            $table->unsignedInteger('discount_value');
            $table->unsignedInteger('max_discount_bdt')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->date('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'expires_at'], 'promo_codes_active_expires_idx');
        });

        Schema::create('promo_code_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_code_id')->constrained('promo_codes')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('appointment_id')->unique()->constrained('appointments')->restrictOnDelete();
            $table->unsignedInteger('discount_amount');
            $table->timestamp('created_at')->nullable();

            $table->unique(['promo_code_id', 'user_id'], 'promo_redemptions_code_user_unique');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('promo_code_id')
                ->nullable()
                ->after('booking_deposit')
                ->constrained('promo_codes')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations in dependency-safe order.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promo_code_id');
        });

        Schema::dropIfExists('promo_code_redemptions');
        Schema::dropIfExists('promo_codes');
    }
};
