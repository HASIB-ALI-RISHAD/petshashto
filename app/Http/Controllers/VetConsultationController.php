<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\PreventiveRecord;
use App\Models\VetProfile;
use App\Services\GeminiVetService;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VetConsultationController extends Controller
{
    public function show(Request $request, Appointment $appointment): View
    {
        $this->authorizeVetAppointment($appointment);

        $appointment->load([
            'pet.preventiveRecords.vet',
            'pet.medicalRecords.vet.vetProfile',
            'pet.medicalRecords.appointment',
            'owner',
            'invoice',
            'medicalRecord.carePlanTasks',
        ]);

        $pet = $appointment->pet;
        $record = $appointment->medicalRecord;
        $vetProfile = Auth::user()->vetProfile;

        $timelineFilter = $pet::normalizeTimelineFilter($request->query('timeline'));
        $timelineEntries = $pet->unifiedMedicalTimeline($timelineFilter);

        return view('vet.consultation', [
            'appointment' => $appointment,
            'pet' => $pet,
            'record' => $record,
            'vetProfile' => $vetProfile,
            'timelineEntries' => $timelineEntries,
            'timelineFilter' => $timelineFilter,
            'weightPoints' => $pet->weightTrendPoints(),
            'frequencyPresets' => PetshashtoTaxonomy::RX_FREQUENCY_PRESETS,
            'careTaskTimes' => PetshashtoTaxonomy::CARE_TASK_TIMES,
            'careTypes' => PetshashtoTaxonomy::PREVENTIVE_CARE_TYPES,
        ]);
    }

    public function start(Appointment $appointment): RedirectResponse
    {
        $this->authorizeVetAppointment($appointment);

        $started = DB::transaction(function () use ($appointment): bool {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isActionable()) {
                return false;
            }
            if ($locked->status === 'confirmed') {
                $locked->update(['status' => 'in_progress']);
            }

            return true;
        });

        if (! $started) {
            return redirect()
                ->route('vet.dashboard')
                ->with('error', 'Only confirmed or in-progress Appointments can be started.');
        }

        return redirect()
            ->route('vet.appointments.show', $appointment)
            ->with('success', "Consultation started for {$appointment->booking_code}.");
    }

    public function reschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorizeVetAppointment($appointment);

        $validated = $request->validate([
            'appointment_date' => ['required', 'date_format:Y-m-d'],
            'time_window' => ['required', 'string', 'max:60'],
        ]);

        $targetDate = Carbon::createFromFormat('Y-m-d', $validated['appointment_date'])->startOfDay();
        $today = now()->startOfDay();
        $maxDate = $today->copy()->addDays(PetshashtoTaxonomy::BOOKING_HORIZON_DAYS);

        if ($targetDate->lessThan($today) || $targetDate->greaterThan($maxDate)) {
            throw ValidationException::withMessages([
                'appointment_date' => 'Rescheduled date must be between today and 30 days ahead.',
            ]);
        }

        DB::transaction(function () use ($appointment, $targetDate, $validated): void {
            $vetProfile = VetProfile::query()
                ->where('user_id', Auth::id())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAppointment = Appointment::query()
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedAppointment->isActionable()) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'Only confirmed or in-progress Appointments can be rescheduled.',
                ]);
            }

            if (! $vetProfile->isWorkingOnDate($targetDate)) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'Your Clinic is closed on '.$targetDate->format('l').'. Choose a working day.',
                ]);
            }

            if (! in_array($validated['time_window'], $vetProfile->timeWindowsList(), true)) {
                throw ValidationException::withMessages([
                    'time_window' => 'Selected Time Window is not in your Clinic schedule.',
                ]);
            }

            $bookedCount = $vetProfile->bookedSlotsCountFor($targetDate, $validated['time_window'], $lockedAppointment->id);
            if ($bookedCount >= (int) $vetProfile->slots_per_window) {
                throw ValidationException::withMessages([
                    'time_window' => 'Selected Time Window is already FULL on that date.',
                ]);
            }

            $lockedAppointment->update([
                'appointment_date' => $targetDate->toDateString(),
                'time_window' => $validated['time_window'],
            ]);
        });

        return back()->with('success', "Appointment {$appointment->booking_code} rescheduled; existing Invoice carries forward unchanged.");
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorizeVetAppointment($appointment);

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $cancelled = DB::transaction(function () use ($appointment, $validated): bool {
            $lockedAppointment = Appointment::query()
                ->with(['invoice', 'promoCodeRedemption'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedAppointment->isActionable()) {
                return false;
            }

            $lockedAppointment->cancelAndRefund('vet', $validated['cancellation_reason']);

            return true;
        });

        if (! $cancelled) {
            return redirect()
                ->route('vet.dashboard')
                ->with('error', 'Only active confirmed or in-progress Appointments can be cancelled.');
        }

        return redirect()
            ->route('vet.dashboard')
            ->with('success', "Appointment {$appointment->booking_code} cancelled and online payment refunded.");
    }

    public function markNoShow(Appointment $appointment): RedirectResponse
    {
        $this->authorizeVetAppointment($appointment);

        $marked = DB::transaction(function () use ($appointment): bool {
            $lockedAppointment = Appointment::query()
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedAppointment->isActionable()) {
                return false;
            }

            if (! $lockedAppointment->canMarkNoShow()) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'No-Show can only be marked on or after the scheduled Appointment date.',
                ]);
            }

            $lockedAppointment->update([
                'status' => 'no_show',
            ]);

            return true;
        });

        if (! $marked) {
            return redirect()
                ->route('vet.dashboard')
                ->with('error', 'Only active Appointments can be marked as No-Show.');
        }

        return redirect()
            ->route('vet.dashboard')
            ->with('success', "Appointment {$appointment->booking_code} marked as No-Show. Non-refundable Booking Deposit retained.");
    }

    public function complete(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorizeVetAppointment($appointment);

        $payload = $this->validateClinicalPayload($request, true);

        $record = DB::transaction(function () use ($appointment, $payload): ?MedicalRecord {
            $lockedAppointment = Appointment::query()
                ->with(['pet', 'medicalRecord'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedAppointment->isActionable() || $lockedAppointment->medicalRecord !== null) {
                return null;
            }

            $now = now();

            $record = MedicalRecord::create(array_merge([
                'appointment_id' => $lockedAppointment->id,
                'pet_id' => $lockedAppointment->pet_id,
                'vet_id' => Auth::id(),
                'ai_source' => $payload['ai_source'],
                'vet_signed_at' => $now,
                'amended_at' => null,
            ], $this->clinicalAttributes($payload)));

            $record->syncCarePlanTasks($payload['tasks']);

            $lockedAppointment->update(['status' => 'completed']);

            if ($payload['recorded_weight_kg'] !== null && $lockedAppointment->pet) {
                $lockedAppointment->pet->update(['weight_kg' => $payload['recorded_weight_kg']]);
            }

            if ($payload['preventive'] !== null) {
                PreventiveRecord::create([
                    'pet_id' => $lockedAppointment->pet_id,
                    'vet_id' => Auth::id(),
                    'item_name' => $payload['preventive']['item_name'],
                    'care_type' => $payload['preventive']['care_type'],
                    'administered_date' => $now->toDateString(),
                    'next_due_date' => $payload['preventive']['next_due_date'],
                    'batch_no' => $payload['preventive']['batch_no'],
                    'notes' => "Logged during Consultation {$lockedAppointment->booking_code}.",
                ]);
            }

            return $record;
        });

        if (! $record) {
            return redirect()
                ->route('vet.appointments.show', $appointment)
                ->with('error', 'This Appointment has already been signed or cannot be completed.');
        }

        return redirect()
            ->route('prescriptions.show', $record)
            ->with('success', 'Consultation completed and Digital Prescription signed.');
    }

    public function amend(Request $request, MedicalRecord $record): RedirectResponse
    {
        abort_unless((int) $record->vet_id === (int) Auth::id(), 403, 'You are not the attending Veterinarian for this Digital Prescription.');

        $payload = $this->validateClinicalPayload($request, false);

        DB::transaction(function () use ($record, $payload): void {
            $lockedRecord = MedicalRecord::query()
                ->with('pet')
                ->whereKey($record->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedRecord->isAmendable(), 403, 'The 24-hour post-sign amendment window for this Digital Prescription has closed.');

            $lockedRecord->update(array_merge($this->clinicalAttributes($payload), [
                'ai_source' => $payload['ai_source'] ?? $lockedRecord->ai_source,
                'amended_at' => now(),
            ]));

            $lockedRecord->syncCarePlanTasks($payload['tasks']);

            $pet = $lockedRecord->pet;
            if ($pet && $payload['recorded_weight_kg'] !== null) {
                $latestId = $pet->medicalRecords()->value('id');
                if ((int) $latestId === (int) $lockedRecord->id) {
                    $pet->update(['weight_kg' => $payload['recorded_weight_kg']]);
                }
            }
        });

        return redirect()
            ->route('prescriptions.show', $record)
            ->with('success', 'Digital Prescription amended within the 24-hour window.');
    }

    public function draftAiSoap(Request $request, Appointment $appointment, GeminiVetService $gemini): JsonResponse
    {
        $this->authorizeVetAppointment($appointment);

        $appointment->loadMissing(['pet', 'medicalRecord']);

        if (in_array($appointment->status, ['cancelled', 'no_show'], true)) {
            return response()->json([
                'message' => 'AI Clinical Copilot cannot draft for cancelled or no-show Appointments.',
            ], 422);
        }

        if ($appointment->medicalRecord !== null && ! $appointment->medicalRecord->isAmendable()) {
            return response()->json([
                'message' => 'This Digital Prescription is locked after the 24-hour amendment window.',
            ], 403);
        }

        $validated = $request->validate([
            'shorthand_notes' => ['nullable', 'string', 'max:2000'],
            'recorded_weight_kg' => ['nullable', 'numeric', 'min:0.05', 'max:150'],
            'temperature_c' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'regenerate' => ['nullable', 'boolean'],
        ]);

        $draft = $gemini->draftConsultationCopilot(
            $appointment,
            $validated['shorthand_notes'] ?? null,
            isset($validated['recorded_weight_kg']) && $validated['recorded_weight_kg'] !== '' ? (float) $validated['recorded_weight_kg'] : null,
            isset($validated['temperature_c']) && $validated['temperature_c'] !== '' ? (float) $validated['temperature_c'] : null,
            $request->boolean('regenerate')
        );

        return response()->json($draft);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function clinicalAttributes(array $payload): array
    {
        return [
            'recorded_weight_kg' => $payload['recorded_weight_kg'],
            'temperature_c' => $payload['temperature_c'],
            'shorthand_notes' => $payload['shorthand_notes'],
            'soap_subjective' => $payload['soap_subjective'],
            'soap_objective' => $payload['soap_objective'],
            'soap_assessment' => $payload['soap_assessment'],
            'soap_plan' => $payload['soap_plan'],
            'safety_warnings' => $payload['safety_warnings'],
            'rx_items' => $payload['rx_items'],
            'care_plan_days' => $payload['care_plan_days'],
            'care_plan_diet' => $payload['care_plan_diet'],
            'care_plan_red_flags' => $payload['care_plan_red_flags'],
            'follow_up_date' => $payload['follow_up_date'],
        ];
    }

    /**
     * Validate SOAP, 0-or-more 5-field Digital Rx rows, Care Plan tasks, and optional Preventive Record log.
     *
     * @return array<string, mixed>
     */
    private function validateClinicalPayload(Request $request, bool $allowPreventiveLog): array
    {
        $rules = [
            'recorded_weight_kg' => ['nullable', 'numeric', 'min:0.05', 'max:150'],
            'temperature_c' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'shorthand_notes' => ['nullable', 'string', 'max:2000'],
            'soap_subjective' => ['required', 'string', 'max:3000'],
            'soap_objective' => ['required', 'string', 'max:3000'],
            'soap_assessment' => ['required', 'string', 'max:3000'],
            'soap_plan' => ['required', 'string', 'max:3000'],
            'safety_warnings' => ['nullable', 'string', 'max:2000'],
            'rx_items' => ['nullable', 'array', 'max:25'],
            'rx_items.*.medicine' => ['nullable', 'string', 'max:150'],
            'rx_items.*.dosage' => ['nullable', 'string', 'max:120'],
            'rx_items.*.frequency' => ['nullable', 'string', 'max:120'],
            'rx_items.*.duration' => ['nullable', 'string', 'max:100'],
            'rx_items.*.notes' => ['nullable', 'string', 'max:255'],
            'care_plan_days' => ['required', 'integer', 'min:'.PetshashtoTaxonomy::CARE_PLAN_MIN_DAYS, 'max:'.PetshashtoTaxonomy::CARE_PLAN_MAX_DAYS],
            'care_plan_diet' => ['nullable', 'string', 'max:1500'],
            'care_plan_red_flags' => ['nullable', 'array', 'max:15'],
            'care_plan_red_flags.*' => ['nullable', 'string', 'max:255'],
            'tasks' => ['nullable', 'array', 'max:30'],
            'tasks.*.id' => ['nullable', 'integer'],
            'tasks.*.time_of_day' => ['nullable', 'string', Rule::in(PetshashtoTaxonomy::CARE_TASK_TIMES)],
            'tasks.*.task_text' => ['nullable', 'string', 'max:255'],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d'],
            'ai_source' => ['nullable', 'string', Rule::in(PetshashtoTaxonomy::AI_SOURCES)],
        ];

        if ($allowPreventiveLog) {
            $rules['preventive_item_name'] = ['nullable', 'string', 'max:120'];
            $rules['preventive_care_type'] = ['nullable', 'required_with:preventive_item_name', 'string', Rule::in(PetshashtoTaxonomy::PREVENTIVE_CARE_TYPES)];
            $rules['preventive_next_due_date'] = ['nullable', 'required_with:preventive_item_name', 'date_format:Y-m-d'];
            $rules['preventive_batch_no'] = ['nullable', 'string', 'max:60'];
        }

        $validated = $request->validate($rules);

        $rxItems = [];
        foreach ($request->input('rx_items', []) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $medicine = trim((string) ($row['medicine'] ?? ''));
            $dosage = trim((string) ($row['dosage'] ?? ''));
            $frequency = trim((string) ($row['frequency'] ?? ''));
            $duration = trim((string) ($row['duration'] ?? ''));
            $notes = trim((string) ($row['notes'] ?? ''));

            if ($medicine === '' && $dosage === '' && $frequency === '' && $duration === '' && $notes === '') {
                continue;
            }

            if ($medicine === '') {
                throw ValidationException::withMessages([
                    "rx_items.{$index}.medicine" => 'Medicine Name is required for every non-blank Digital Prescription row.',
                ]);
            }

            $rxItems[] = [
                'medicine' => $medicine,
                'dosage' => $dosage,
                'frequency' => $frequency,
                'duration' => $duration,
                'notes' => $notes,
            ];
        }

        $tasks = [];
        foreach ($request->input('tasks', []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $text = trim((string) ($row['task_text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $timeOfDay = (string) ($row['time_of_day'] ?? 'Anytime');
            if (! in_array($timeOfDay, PetshashtoTaxonomy::CARE_TASK_TIMES, true)) {
                $timeOfDay = 'Anytime';
            }
            $tasks[] = [
                'id' => isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null,
                'time_of_day' => $timeOfDay,
                'task_text' => $text,
            ];
        }

        $redFlags = array_values(array_filter(array_map(
            fn ($item): string => trim((string) $item),
            $request->input('care_plan_red_flags', [])
        ), fn (string $val): bool => $val !== ''));

        $preventive = null;
        if ($allowPreventiveLog) {
            $itemName = trim((string) ($validated['preventive_item_name'] ?? ''));
            if ($itemName !== '') {
                $preventive = [
                    'item_name' => $itemName,
                    'care_type' => (string) $validated['preventive_care_type'],
                    'next_due_date' => (string) $validated['preventive_next_due_date'],
                    'batch_no' => trim((string) ($validated['preventive_batch_no'] ?? '')) ?: null,
                ];
            }
        }

        return [
            'recorded_weight_kg' => isset($validated['recorded_weight_kg']) && $validated['recorded_weight_kg'] !== '' ? $validated['recorded_weight_kg'] : null,
            'temperature_c' => isset($validated['temperature_c']) && $validated['temperature_c'] !== '' ? $validated['temperature_c'] : null,
            'shorthand_notes' => trim((string) ($validated['shorthand_notes'] ?? '')) ?: null,
            'soap_subjective' => trim((string) $validated['soap_subjective']),
            'soap_objective' => trim((string) $validated['soap_objective']),
            'soap_assessment' => trim((string) $validated['soap_assessment']),
            'soap_plan' => trim((string) $validated['soap_plan']),
            'safety_warnings' => trim((string) ($validated['safety_warnings'] ?? '')) ?: null,
            'rx_items' => $rxItems,
            'care_plan_days' => (int) $validated['care_plan_days'],
            'care_plan_diet' => trim((string) ($validated['care_plan_diet'] ?? '')) ?: null,
            'care_plan_red_flags' => $redFlags,
            'ai_source' => $validated['ai_source'] ?? null,
            'follow_up_date' => $validated['follow_up_date'] ?? null,
            'tasks' => $tasks,
            'preventive' => $preventive,
        ];
    }

    private function authorizeVetAppointment(Appointment $appointment): void
    {
        abort_unless((int) $appointment->vet_id === (int) Auth::id(), 403, 'You are not the attending Veterinarian for this Appointment.');
    }
}
