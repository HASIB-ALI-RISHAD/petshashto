<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('care_plan_checkoffs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('care_plan_task_id')->constrained('care_plan_tasks')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_number');
            $table->dateTime('completed_at');

            $table->unique(['care_plan_task_id', 'day_number'], 'care_plan_checkoffs_task_day_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('care_plan_checkoffs');
    }
};
