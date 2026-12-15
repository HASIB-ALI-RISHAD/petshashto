<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarePlanCheckoff extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'care_plan_task_id',
        'day_number',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'day_number' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function carePlanTask(): BelongsTo
    {
        return $this->belongsTo(CarePlanTask::class, 'care_plan_task_id');
    }
}
