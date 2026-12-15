<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CarePlanTask extends Model
{
    protected $fillable = [
        'medical_record_id',
        'time_of_day',
        'task_text',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class, 'medical_record_id');
    }

    public function checkoffs(): HasMany
    {
        return $this->hasMany(CarePlanCheckoff::class, 'care_plan_task_id')
            ->orderBy('day_number');
    }

    public function isCompletedOnDay(int $dayNumber): bool
    {
        if ($this->relationLoaded('checkoffs')) {
            return $this->checkoffs->contains('day_number', $dayNumber);
        }

        return $this->checkoffs()->where('day_number', $dayNumber)->exists();
    }
}
