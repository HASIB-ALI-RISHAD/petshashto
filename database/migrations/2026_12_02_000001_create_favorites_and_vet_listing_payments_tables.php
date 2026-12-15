<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create normalized Favorite Veterinarians and Veterinarian Listing Plan Payment tables (MariaDB 10.4 basic InnoDB SQL).
     */
    public function up(): void
    {
        Schema::create('favorite_vets', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('vet_profile_id')->constrained('vet_profiles')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_id', 'vet_profile_id']);
            $table->index('vet_profile_id', 'favorite_vets_vet_idx');
        });

        Schema::create('vet_listing_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vet_profile_id')->constrained('vet_profiles')->restrictOnDelete();
            $table->string('entry_type', 20);
            $table->unsignedInteger('amount_bdt');
            $table->unsignedSmallInteger('days_added')->default(30);
            $table->string('payment_method', 40);
            $table->dateTime('period_starts_at');
            $table->dateTime('period_ends_at');
            $table->foreignId('granted_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['vet_profile_id', 'created_at'], 'vet_listing_payments_vet_created_idx');
            $table->index(['entry_type', 'created_at'], 'vet_listing_payments_type_created_idx');
        });
    }

    /**
     * Reverse the migrations in dependency-safe order.
     */
    public function down(): void
    {
        Schema::dropIfExists('vet_listing_payments');
        Schema::dropIfExists('favorite_vets');
    }
};
