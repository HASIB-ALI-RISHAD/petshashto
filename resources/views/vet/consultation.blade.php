@extends('layouts.portal')

@section('title', 'Consultation Room — '.$appointment->booking_code)

@section('portal_content')
@php
    $isAmendMode = $record !== null && $record->isAmendable();
    $isLockedReadOnly = ($record !== null && ! $record->isAmendable()) || in_array($appointment->status, ['cancelled', 'no_show'], true);

    $rxSeed = old('rx_items', $record?->rx_items ?? []);
    if (! is_array($rxSeed)) {
        $rxSeed = [];
    }

    $taskSeed = old('tasks');
    if (! is_array($taskSeed)) {
        $taskSeed = $record
            ? $record->carePlanTasks->map(fn ($t) => [
                'id' => $t->id,
                'time_of_day' => $t->time_of_day,
                'task_text' => $t->task_text,
            ])->all()
            : [['id' => '', 'time_of_day' => 'Morning', 'task_text' => '']];
    }

    $redFlagSeed = old('care_plan_red_flags', $record?->care_plan_red_flags ?? []);
    if (! is_array($redFlagSeed) || $redFlagSeed === []) {
        $redFlagSeed = [''];
    }
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="{{ route('vet.dashboard') }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">
        ← Back to Patient Queue
    </a>
    <div class="d-flex gap-2">
        @if($record)
            <a href="{{ route('prescriptions.show', $record) }}" class="btn btn-sm ps-btn-pine">View Printable Digital Rx</a>
        @endif
        @if($appointment->invoice)
            <a href="{{ route('invoices.show', $appointment->invoice) }}" class="btn btn-sm ps-btn-outline">View Invoice</a>
        @endif
    </div>
</div>

<div class="row g-4">
    {{-- Left Column: Pet Passport Context, Preventive Badges & Longitudinal History --}}
    <div class="col-lg-4">
        <div class="ps-frame p-4 mb-3">
            <div class="d-flex align-items-center gap-3 mb-3">
                @if($pet->photoUrl())
                    <img src="{{ $pet->photoUrl() }}" alt="{{ $pet->name }}" class="ps-avatar">
                @else
                    <div class="ps-monogram">{{ $pet->monogram() }}</div>
                @endif
                <div>
                    <h2 class="ps-serif fs-4 mb-0">
                        {{ $pet->name }}
                        @if($pet->trashed())
                            <span class="ps-tag ps-tag-sand ms-1">(Archived)</span>
                        @endif
                    </h2>
                    <div class="small ps-muted">{{ $pet->species }} · {{ $pet->breed }}</div>
                    <div class="small ps-muted">{{ $pet->gender }} · {{ $pet->age_months }}m · {{ $pet->weight_kg }} kg</div>
                </div>
            </div>

            @if($pet->allergies)
                <div class="p-2 px-3 rounded-3 small mb-3" style="background:var(--ps-crimson-tint);color:var(--ps-crimson);">
                    <strong>Allergies:</strong> {{ $pet->allergies }}
                </div>
            @else
                <div class="p-2 px-3 rounded-3 small mb-3 ps-muted" style="background:var(--ps-canvas);">
                    No known drug or food allergies recorded on Pet Passport.
                </div>
            @endif

            <div class="small">
                <div><strong>Pet Parent:</strong> {{ $appointment->owner?->name }}</div>
                <div class="ps-muted">{{ $appointment->owner?->phone ?? $appointment->owner?->email }}</div>
                <div class="mt-2">
                    <span class="ps-tag {{ $appointment->triageBadgeClass() }}">{{ $appointment->triage_level }}</span>
                    <span class="ps-tag {{ $appointment->statusBadgeClass() }} ms-1">{{ $appointment->statusLabel() }}</span>
                </div>
                <div class="mt-2"><strong>Intake Symptoms:</strong> {{ $appointment->symptoms }}</div>
            </div>
        </div>

        <div class="ps-frame p-4 mb-3">
            <h3 class="ps-serif fs-5 mb-2">Preventive Records ({{ $preventiveRecords->count() }})</h3>
            @forelse($preventiveRecords as $prev)
                <div class="small py-2 border-bottom" style="border-color:rgba(20,49,41,0.08) !important;">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <strong>{{ $prev->item_name }}</strong>
                        <span class="ps-tag {{ $prev->countdownBadgeClass() }}">{{ $prev->countdownLabel() }}</span>
                    </div>
                    <div class="ps-muted">{{ $prev->care_type }} · {{ $prev->loggedByLabel() }}</div>
                </div>
            @empty
                <div class="small ps-muted">No Preventive Records logged yet.</div>
            @endforelse
        </div>

        <div class="ps-frame p-4">
            <h3 class="ps-serif fs-5 mb-2">Weight History &amp; Prior Consultations ({{ $priorConsultations->count() }})</h3>
            @php
                $weightEntries = $priorConsultations->filter(fn ($p): bool => $p->recorded_weight_kg !== null);
            @endphp
            @if($weightEntries->isNotEmpty())
                <div class="small mb-2 d-flex flex-wrap gap-1">
                    @foreach($weightEntries as $entry)
                        <span class="ps-tag ps-tag-sand">{{ $entry->vet_signed_at?->format('M d') }}: {{ $entry->recorded_weight_kg }} kg</span>
                    @endforeach
                </div>
            @endif
            @forelse($priorConsultations as $prior)
                <div class="small py-2 border-bottom" style="border-color:rgba(20,49,41,0.08) !important;">
                    <strong>{{ $prior->vet_signed_at?->format('M d, Y') }}</strong> · {{ $prior->vet?->name }}
                    @if($prior->recorded_weight_kg)
                        <span class="ps-muted">({{ $prior->recorded_weight_kg }} kg)</span>
                    @endif
                    <div>{{ $prior->soap_assessment }}</div>
                    <div class="ps-muted">{{ $prior->soap_plan }}</div>
                </div>
            @empty
                <div class="small ps-muted">First Consultation for this Pet Passport.</div>
            @endforelse
        </div>
    </div>

    {{-- Right Column: Clinical Authoring / 24h Amendment / Read-Only Locked View --}}
    <div class="col-lg-8">
        <div class="ps-frame p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <span class="ps-tag ps-tag-pine mb-2">CONSULTATION ROOM · {{ $appointment->booking_code }}</span>
                    <h1 class="ps-serif fs-2 mb-1">{{ $appointment->consultModeLabel() }} · {{ $appointment->visit_reason }}</h1>
                    <div class="small ps-muted">{{ $appointment->appointment_date->format('D, d M Y') }} · {{ $appointment->time_window }}</div>
                </div>

                @if($isAmendMode)
                    <span class="ps-tag ps-tag-ochre">24-Hour Amendment Window Open (until {{ $record->amendmentDeadline()->format('M d, h:i A') }})</span>
                @elseif($record)
                    <span class="ps-tag ps-tag-sand">Locked Read-Only (24h Window Closed)</span>
                @endif
            </div>

            @if($isLockedReadOnly)
                <div class="p-3 rounded-3 small mb-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                    @if($record)
                        <strong>Signed Clinical Record (Read-Only):</strong> Signed on {{ $record->vet_signed_at->format('M d, Y h:i A') }}.
                        @if($record->amended_at)
                            Last amended {{ $record->amended_at->format('M d, Y h:i A') }}.
                        @endif
                        The 24-hour amendment window has closed; view or print the Digital Prescription using the button above.
                    @else
                        <strong>Appointment {{ $appointment->statusLabel() }}:</strong> {{ $appointment->cancellation_reason ?? 'No clinical record authored.' }}
                    @endif
                </div>
            @else
                <form method="POST" action="{{ $isAmendMode ? route('vet.prescriptions.amend', $record) : route('vet.appointments.complete', $appointment) }}" id="consultation-form">
                    @csrf
                    @if($isAmendMode)
                        @method('PUT')
                    @endif

                    {{-- Vitals & Shorthand --}}
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Recorded Weight (kg)</label>
                            <input type="number" step="0.01" min="0.05" max="150" name="recorded_weight_kg" value="{{ old('recorded_weight_kg', $record?->recorded_weight_kg ?? $pet->weight_kg) }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Temperature (°C)</label>
                            <input type="number" step="0.1" min="30" max="45" name="temperature_c" value="{{ old('temperature_c', $record?->temperature_c) }}" class="form-control" placeholder="e.g. 38.5">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Follow-Up Date (Optional)</label>
                            <input type="date" name="follow_up_date" id="follow-up-date-input" value="{{ old('follow_up_date', $record?->follow_up_date?->toDateString()) }}" min="{{ now()->toDateString() }}" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Clinical Shorthand Notes (Optional)</label>
                            <textarea name="shorthand_notes" rows="2" class="form-control" placeholder="Quick exam observations...">{{ old('shorthand_notes', $record?->shorthand_notes) }}</textarea>
                        </div>
                    </div>

                    {{-- SOAP Documentation --}}
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Subjective (S)</label>
                            <textarea name="soap_subjective" rows="3" class="form-control" required>{{ old('soap_subjective', $record?->soap_subjective ?? $appointment->symptoms) }}</textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Objective (O)</label>
                            <textarea name="soap_objective" rows="3" class="form-control" required>{{ old('soap_objective', $record?->soap_objective) }}</textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Assessment (A)</label>
                            <textarea name="soap_assessment" rows="3" class="form-control" required>{{ old('soap_assessment', $record?->soap_assessment) }}</textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Plan (P)</label>
                            <textarea name="soap_plan" rows="3" class="form-control" required>{{ old('soap_plan', $record?->soap_plan) }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Drug Safety &amp; Contraindication Warnings (Optional)</label>
                            <input type="text" name="safety_warnings" value="{{ old('safety_warnings', $record?->safety_warnings) }}" class="form-control" placeholder="e.g. Check allergy history; avoid human Paracetamol/Napa">
                        </div>
                    </div>

                    {{-- Interactive 5-Field Manual Digital Prescription (Rx) Builder --}}
                    <div class="p-3 rounded-3 mb-4" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div>
                                <h2 class="ps-serif fs-4 mb-0">Manual Digital Prescription (Rx)</h2>
                                <div class="small ps-muted">0 medication rows allowed for wellness/vaccine visits. Medicine Name is required per row added.</div>
                            </div>
                            <button type="button" id="add-rx-row-btn" class="btn btn-sm ps-btn-outline">+ Add Medication</button>
                        </div>

                        <datalist id="rx-frequency-presets">
                            @foreach($frequencyPresets as $preset)
                                <option value="{{ $preset }}"></option>
                            @endforeach
                        </datalist>

                        <div id="rx-rows-container" class="d-grid gap-2">
                            @foreach($rxSeed as $idx => $item)
                                @include('vet.partials.rx-row', ['idx' => $idx, 'item' => $item])
                            @endforeach
                        </div>
                        <template id="rx-row-template">
                            @include('vet.partials.rx-row', ['idx' => '__IDX__', 'item' => []])
                        </template>
                    </div>

                    {{-- Interactive Care Plan & Checklist Builder --}}
                    <div class="p-3 rounded-3 mb-4" style="background:var(--ps-sage-tint);border:1px solid rgba(20,49,41,0.16);">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div>
                                <h2 class="ps-serif fs-4 mb-0">Post-Visit Care Plan</h2>
                                <div class="small ps-muted">Directly powers the Pet Parent's Day 1…N Interactive Care Checklist.</div>
                            </div>
                            <button type="button" id="add-task-row-btn" class="btn btn-sm ps-btn-outline">+ Add Care Task</button>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Duration (1–14 Days)</label>
                                <input type="number" min="1" max="14" name="care_plan_days" id="care-plan-days-input" value="{{ old('care_plan_days', $record?->care_plan_days ?? 5) }}" class="form-control" required>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">Diet &amp; Hydration Guidance</label>
                                <input type="text" name="care_plan_diet" value="{{ old('care_plan_diet', $record?->care_plan_diet) }}" class="form-control" placeholder="e.g. Small frequent wet food meals; fresh clean water">
                            </div>
                        </div>

                        <div id="care-tasks-container" class="d-grid gap-2 mb-3">
                            @foreach($taskSeed as $idx => $task)
                                @include('vet.partials.task-row', ['idx' => $idx, 'task' => $task, 'careTaskTimes' => $careTaskTimes])
                            @endforeach
                        </div>
                        <template id="task-row-template">
                            @include('vet.partials.task-row', ['idx' => '__IDX__', 'task' => [], 'careTaskTimes' => $careTaskTimes])
                        </template>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-semibold">Red-Flag Warning Signs</span>
                            <button type="button" id="add-flag-row-btn" class="btn btn-sm ps-btn-outline">+ Add Warning</button>
                        </div>
                        <div id="red-flags-container" class="d-grid gap-2">
                            @foreach($redFlagSeed as $flag)
                                @include('vet.partials.flag-row', ['flag' => $flag])
                            @endforeach
                        </div>
                        <template id="flag-row-template">
                            @include('vet.partials.flag-row', ['flag' => ''])
                        </template>
                    </div>

                    @if(! $isAmendMode)
                        {{-- Optional Vet-Logged Preventive Record on Sign --}}
                        <div class="p-3 rounded-3 mb-4" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                            <div class="fw-semibold small mb-2">Optional: Log Administered Preventive Record (Veterinarian-Verified)</div>
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <input type="text" name="preventive_item_name" value="{{ old('preventive_item_name') }}" class="form-control form-control-sm" placeholder="Vaccine / Dewormer Name">
                                </div>
                                <div class="col-md-3">
                                    <select name="preventive_care_type" class="form-select form-select-sm">
                                        @foreach($careTypes as $type)
                                            <option value="{{ $type }}" @selected(old('preventive_care_type', 'Vaccine') === $type)>{{ $type }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <input type="date" name="preventive_next_due_date" value="{{ old('preventive_next_due_date') }}" class="form-control form-control-sm" title="Next Due Date">
                                </div>
                                <div class="col-md-2">
                                    <input type="text" name="preventive_batch_no" value="{{ old('preventive_batch_no') }}" class="form-control form-control-sm" placeholder="Batch #">
                                </div>
                            </div>
                        </div>
                    @endif

                    <button type="submit" class="btn ps-btn-pine px-4">
                        {{ $isAmendMode ? 'Save 24-Hour Amendment & Update Digital Rx' : 'Complete & Sign Digital Prescription' }}
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const rxContainer = document.getElementById('rx-rows-container');
    const rxTemplate = document.getElementById('rx-row-template');
    const addRxBtn = document.getElementById('add-rx-row-btn');
    const tasksContainer = document.getElementById('care-tasks-container');
    const taskTemplate = document.getElementById('task-row-template');
    const addTaskBtn = document.getElementById('add-task-row-btn');
    const flagsContainer = document.getElementById('red-flags-container');
    const flagTemplate = document.getElementById('flag-row-template');
    const addFlagBtn = document.getElementById('add-flag-row-btn');
    const followUpInput = document.getElementById('follow-up-date-input');
    const careDaysInput = document.getElementById('care-plan-days-input');

    let rxIndex = rxContainer ? rxContainer.querySelectorAll('.js-rx-row').length : 0;
    let taskIndex = tasksContainer ? tasksContainer.querySelectorAll('.js-task-row').length : 0;

    function appendFromTemplate(container, templateEl, idx) {
        if (!container || !templateEl) return;
        const html = idx !== null
            ? templateEl.innerHTML.replaceAll('__IDX__', String(idx))
            : templateEl.innerHTML;
        container.insertAdjacentHTML('beforeend', html);
    }

    if (addRxBtn) {
        addRxBtn.addEventListener('click', function () {
            appendFromTemplate(rxContainer, rxTemplate, rxIndex++);
        });
    }

    if (addTaskBtn) {
        addTaskBtn.addEventListener('click', function () {
            appendFromTemplate(tasksContainer, taskTemplate, taskIndex++);
        });
    }

    if (addFlagBtn) {
        addFlagBtn.addEventListener('click', function () {
            appendFromTemplate(flagsContainer, flagTemplate, null);
        });
    }

    document.addEventListener('click', function (event) {
        const removeBtn = event.target.closest('.js-remove-row');
        if (!removeBtn) return;
        const row = removeBtn.closest('.js-rx-row, .js-task-row, .js-flag-row');
        if (row) row.remove();
    });

    if (followUpInput && careDaysInput) {
        followUpInput.addEventListener('change', function () {
            if (!followUpInput.value) return;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const target = new Date(followUpInput.value + 'T00:00:00');
            const diffDays = Math.round((target - today) / 86400000);
            if (diffDays >= 1 && diffDays <= 14) {
                careDaysInput.value = String(diffDays);
            }
        });
    }
});
</script>
@endpush
