<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MedicalRecord extends Model
{
    protected $fillable = [
        'appointment_id',
        'pet_id',
        'vet_id',
        'recorded_weight_kg',
        'temperature_c',
        'shorthand_notes',
        'soap_subjective',
        'soap_objective',
        'soap_assessment',
        'soap_plan',
        'safety_warnings',
        'rx_items',
        'care_plan_days',
        'care_plan_diet',
        'care_plan_red_flags',
        'ai_source',
        'follow_up_date',
        'vet_signed_at',
        'amended_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_weight_kg' => 'decimal:2',
            'temperature_c' => 'decimal:1',
            'rx_items' => 'array',
            'care_plan_days' => 'integer',
            'care_plan_red_flags' => 'array',
            'follow_up_date' => 'date',
            'vet_signed_at' => 'datetime',
            'amended_at' => 'datetime',
        ];
    }

    /**
     * Store clean YYYY-MM-DD strings across MariaDB and SQLite for consistent range comparisons.
     */
    protected function followUpDate(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => ($value !== null && $value !== '') ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class, 'pet_id')->withTrashed();
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function carePlanTasks(): HasMany
    {
        return $this->hasMany(CarePlanTask::class, 'medical_record_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function amendmentDeadline(): Carbon
    {
        return $this->vet_signed_at->copy()->addHours(PetshashtoTaxonomy::RX_AMENDMENT_WINDOW_HOURS);
    }

    public function isAmendable(?Carbon $asOf = null): bool
    {
        if (! $this->vet_signed_at) {
            return false;
        }

        return ($asOf ?? now())->lessThanOrEqualTo($this->amendmentDeadline());
    }

    public function isAuthorizedViewer(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $appointment = $this->appointment;

        return $user->role === 'admin'
            || ($user->role === 'vet' && (int) $this->vet_id === (int) $user->id)
            || ($user->role === 'owner' && $appointment && (int) $appointment->owner_id === (int) $user->id);
    }

    /**
     * @return array<string, Collection<int, CarePlanTask>>
     */
    public function groupedCarePlanTasks(): array
    {
        $tasks = $this->carePlanTasks;
        $grouped = [];

        foreach (PetshashtoTaxonomy::CARE_TASK_TIMES as $bucket) {
            $grouped[$bucket] = $tasks->where('time_of_day', $bucket)->values();
        }

        return $grouped;
    }

    /**
     * Update existing tasks in place by id (preserving any Care Plan checkoffs), insert new tasks,
     * delete removed tasks, and prune any checkoffs beyond the updated care_plan_days horizon.
     *
     * @param  list<array{id: ?int, time_of_day: string, task_text: string}>  $tasks
     */
    public function syncCarePlanTasks(array $tasks): void
    {
        $existing = $this->carePlanTasks()->get()->keyBy('id');
        $keptIds = [];

        foreach ($tasks as $index => $taskData) {
            $taskId = isset($taskData['id']) ? (int) $taskData['id'] : null;

            if ($taskId && $existing->has($taskId)) {
                $existingTask = $existing->get($taskId);
                $existingTask->update([
                    'time_of_day' => $taskData['time_of_day'],
                    'task_text' => $taskData['task_text'],
                    'sort_order' => $index,
                ]);
                $keptIds[] = $existingTask->id;
            } else {
                $created = $this->carePlanTasks()->create([
                    'time_of_day' => $taskData['time_of_day'],
                    'task_text' => $taskData['task_text'],
                    'sort_order' => $index,
                ]);
                $keptIds[] = $created->id;
            }
        }

        $this->carePlanTasks()
            ->when($keptIds !== [], fn ($q) => $q->whereNotIn('id', $keptIds))
            ->delete();

        if ($keptIds !== [] && Schema::hasTable('care_plan_checkoffs')) {
            DB::table('care_plan_checkoffs')
                ->whereIn('care_plan_task_id', $keptIds)
                ->where('day_number', '>', (int) $this->care_plan_days)
                ->delete();
        }
    }
}
