<?php

namespace App\Http\Controllers;

use App\Models\CarePlanCheckoff;
use App\Models\CarePlanTask;
use App\Models\MedicalRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OwnerCarePlanController extends Controller
{
    public function index(Request $request): View
    {
        $records = MedicalRecord::query()
            ->whereHas('appointment', fn ($q) => $q->where('owner_id', Auth::id()))
            ->whereHas('carePlanTasks')
            ->with(['pet', 'vet.vetProfile', 'appointment', 'carePlanTasks.checkoffs'])
            ->orderByDesc('vet_signed_at')
            ->orderByDesc('id')
            ->get()
            ->sortByDesc(fn (MedicalRecord $record): int => $record->isCarePlanRunningToday() ? 1 : 0)
            ->values();

        $requestedRecordId = (int) $request->query('record', 0);
        $requestedDay = (int) $request->query('day', 0);

        $activeDays = [];
        foreach ($records as $record) {
            $defaultDay = $record->currentCarePlanDay();
            if ($requestedRecordId === (int) $record->id && $requestedDay >= 1) {
                $defaultDay = min($record->carePlanTotalDays(), $requestedDay);
            }
            $activeDays[$record->id] = $defaultDay;
        }

        return view('owner.care_plans.index', [
            'records' => $records,
            'activeDays' => $activeDays,
            'highlightedRecordId' => $requestedRecordId,
        ]);
    }

    public function toggleCheckoff(Request $request, CarePlanTask $task): JsonResponse
    {
        $task->load('medicalRecord.appointment');
        $record = $task->medicalRecord;
        $appointment = $record?->appointment;

        abort_unless($record && $appointment && (int) $appointment->owner_id === (int) Auth::id(), 403);

        $maxDays = $record->carePlanTotalDays();
        $validated = $request->validate([
            'day_number' => ['required', 'integer', 'min:1', 'max:'.$maxDays],
        ]);
        $dayNumber = (int) $validated['day_number'];

        $checked = DB::transaction(function () use ($task, $dayNumber): bool {
            $existing = CarePlanCheckoff::query()
                ->where('care_plan_task_id', $task->id)
                ->where('day_number', $dayNumber)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();

                return false;
            }

            CarePlanCheckoff::create([
                'care_plan_task_id' => $task->id,
                'day_number' => $dayNumber,
                'completed_at' => now(),
            ]);

            return true;
        });

        $record->load('carePlanTasks.checkoffs');
        $progress = $record->carePlanDayProgress($dayNumber);

        return response()->json([
            'task_id' => $task->id,
            'medical_record_id' => $record->id,
            'day_number' => $dayNumber,
            'checked' => $checked,
            'completed_count' => $progress['completed'],
            'total_count' => $progress['total'],
            'progress_percent' => $progress['percent'],
        ]);
    }
}
