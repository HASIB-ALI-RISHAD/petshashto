<?php

namespace App\Http\Controllers;

use App\Models\CarePlanCheckoff;
use App\Models\CarePlanTask;
use App\Models\MedicalRecord;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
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

        $rawRecord = $request->query('record', 0);
        $rawDay = $request->query('day', 0);
        $requestedRecordId = is_scalar($rawRecord) ? (int) $rawRecord : 0;
        $requestedDay = is_scalar($rawDay) ? (int) $rawDay : 0;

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

        $maxAttempts = 4;
        $checked = false;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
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

                    try {
                        CarePlanCheckoff::create([
                            'care_plan_task_id' => $task->id,
                            'day_number' => $dayNumber,
                            'completed_at' => now(),
                        ]);

                        return true;
                    } catch (UniqueConstraintViolationException) {
                        return CarePlanCheckoff::query()
                            ->where('care_plan_task_id', $task->id)
                            ->where('day_number', $dayNumber)
                            ->lockForUpdate()
                            ->exists();
                    } catch (QueryException $e) {
                        if ($this->isUniqueConstraintException($e)) {
                            return CarePlanCheckoff::query()
                                ->where('care_plan_task_id', $task->id)
                                ->where('day_number', $dayNumber)
                                ->lockForUpdate()
                                ->exists();
                        }

                        throw $e;
                    }
                });

                break;
            } catch (UniqueConstraintViolationException) {
                $checked = CarePlanCheckoff::query()
                    ->where('care_plan_task_id', $task->id)
                    ->where('day_number', $dayNumber)
                    ->exists();
                break;
            } catch (QueryException $e) {
                if ($this->isUniqueConstraintException($e)) {
                    $checked = CarePlanCheckoff::query()
                        ->where('care_plan_task_id', $task->id)
                        ->where('day_number', $dayNumber)
                        ->exists();
                    break;
                }

                if ($this->isTransientLockException($e) && $attempt < $maxAttempts) {
                    usleep(10_000 * $attempt);

                    continue;
                }

                throw $e;
            }
        }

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

    private function isUniqueConstraintException(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '23000'
            || in_array($driverCode, [19, 1062, 2067], true)
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry');
    }

    private function isTransientLockException(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '40001'
            || in_array($driverCode, [5, 6, 1205, 1213], true)
            || str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked')
            || str_contains($message, 'deadlock')
            || str_contains($message, 'lock wait timeout');
    }
}
