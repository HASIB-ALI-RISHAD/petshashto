<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create normalized Pet Passport and Veterinarian profile tables (MariaDB 10.4 basic InnoDB SQL).
     */
    public function up(): void
    {
        Schema::create('pets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('species', 30);
            $table->string('breed', 80);
            $table->date('dob')->nullable();
            $table->unsignedInteger('age_months')->default(12);
            $table->string('gender', 20)->default('Male');
            $table->decimal('weight_kg', 5, 2)->default(3.50);
            $table->text('allergies')->nullable();
            $table->boolean('neutered')->default(false);
            $table->string('microchip_no', 60)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['owner_id', 'deleted_at'], 'pets_owner_deleted_idx');
        });

        Schema::create('vet_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('photo_path', 255)->nullable();
            $table->string('degree', 100)->default('DVM');
            $table->string('specialty', 100)->default('Small Animal Medicine');
            $table->string('clinic_name', 150);
            $table->string('district', 60)->default('Dhaka');
            $table->string('thana_area', 80)->default('Dhanmondi');
            $table->string('clinic_address', 255);
            $table->boolean('offers_clinic')->default(true);
            $table->unsignedInteger('clinic_fee')->default(500);
            $table->boolean('offers_online')->default(true);
            $table->unsignedInteger('online_fee')->default(400);
            $table->boolean('offers_home_visit')->default(false);
            $table->unsignedInteger('home_visit_fee')->default(1200);
            $table->string('available_days', 100)->default('Sat,Sun,Mon,Tue,Wed,Thu');
            $table->text('available_windows');
            $table->unsignedTinyInteger('slots_per_window')->default(3);
            $table->boolean('is_suspended')->default(false);
            $table->string('listing_plan_type', 20)->default('trial');
            $table->dateTime('listing_expires_at');
            $table->text('bio')->nullable();
            $table->timestamps();

            $table->index(['is_suspended', 'listing_expires_at', 'district', 'thana_area'], 'vet_profiles_discovery_idx');
        });

        Schema::create('vet_accepted_species', function (Blueprint $table) {
            $table->foreignId('vet_profile_id')->constrained('vet_profiles')->cascadeOnDelete();
            $table->string('species', 30);

            $table->primary(['vet_profile_id', 'species']);
            $table->index(['species', 'vet_profile_id'], 'vet_species_lookup_idx');
        });

        Schema::create('vet_clinic_services', function (Blueprint $table) {
            $table->foreignId('vet_profile_id')->constrained('vet_profiles')->cascadeOnDelete();
            $table->string('service', 60);

            $table->primary(['vet_profile_id', 'service']);
            $table->index(['service', 'vet_profile_id'], 'vet_services_lookup_idx');
        });
    }

    /**
     * Reverse the migrations in dependency-safe order.
     */
    public function down(): void
    {
        Schema::dropIfExists('vet_clinic_services');
        Schema::dropIfExists('vet_accepted_species');
        Schema::dropIfExists('vet_profiles');
        Schema::dropIfExists('pets');
    }
};
