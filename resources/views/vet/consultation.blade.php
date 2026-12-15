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

            @if(is_array($appointment->ai_triage_json) && isset($appointment->ai_triage_json['headline']))
                @php $triageData = $appointment->ai_triage_json; @endphp
                <div class="mt-3 pt-3 border-top small" style="border-color:rgba(20,49,41,0.1) !important;">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                        <strong style="color:var(--ps-pine);">Pre-Visit Triage Summary</strong>
                        <span class="ps-tag ps-tag-sand">{{ $triageData['source_label'] ?? 'Clinical Fallback Engine' }}</span>
                    </div>
                    <div class="ps-muted mb-1">{{ $triageData['headline'] }}</div>
                    @if(! empty($triageData['never_do_warnings']))
                        <div style="color:var(--ps-crimson);">
                            <strong>Household Warnings:</strong> {{ implode(' ', array_slice($triageData['never_do_warnings'], 0, 2)) }}
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <x-weight-trend-chart :points="$weightPoints" :compact="true" />

        <x-unified-medical-timeline
            :entries="$timelineEntries"
            :filter="$timelineFilter"
            :allow-preventive-actions="false"
            :compact="true"
            :current-appointment-id="$appointment->id"
        />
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
                    <input type="hidden" name="ai_source" id="ai-source-input" value="{{ old('ai_source', $record?->ai_source) }}">

                    {{-- Workflow 3: Optional Non-Destructive AI Clinical Copilot --}}
                    <div class="p-3 rounded-3 mb-4" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="small fw-semibold">Optional AI Clinical Copilot (SOAP, Drug Safety, Rx &amp; Care Plan)</div>
                                <div class="small ps-muted">Manual authoring works standalone. When used, existing clinician notes are never overwritten without confirmation.</div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span id="ai-copilot-source-badge" class="ps-tag ps-tag-sand {{ old('ai_source', $record?->ai_source) ? '' : 'd-none' }}">
                                    {{ old('ai_source', $record?->ai_source) === 'gemini' ? 'Gemini AI' : (old('ai_source', $record?->ai_source) === 'fallback' ? 'Clinical Fallback Engine' : '') }}
                                </span>
                                <button type="button" id="draft-ai-btn" data-ai-soap-url="{{ route('vet.appointments.ai-soap', $appointment) }}" class="btn btn-sm ps-btn-outline">
                                    <i class="bi bi-stars me-1"></i>Draft with AI
                                </button>
                                <button type="button" id="regenerate-ai-btn" class="btn btn-sm ps-btn-outline d-none">
                                    Regenerate
                                </button>
                            </div>
                        </div>

                        <div id="ai-merge-prompt" class="mt-3 p-3 rounded-3 d-none" style="background:var(--ps-ochre-tint);border:1px solid rgba(201,123,36,0.3);">
                            <div class="small fw-semibold mb-2">Existing clinical notes or Rx/Care Plan rows detected. Choose how to apply the AI draft:</div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" id="ai-merge-replace-btn" class="btn btn-sm ps-btn-pine">Replace existing draft</button>
                                <button type="button" id="ai-merge-append-btn" class="btn btn-sm ps-btn-outline">Fill empty fields &amp; append AI rows</button>
                                <button type="button" id="ai-merge-dismiss-btn" class="btn btn-sm btn-outline-secondary">Dismiss</button>
                            </div>
                        </div>
                        <div id="ai-copilot-status" class="small mt-2 d-none"></div>
                    </div>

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

    const draftAiBtn = document.getElementById('draft-ai-btn');
    const regenerateAiBtn = document.getElementById('regenerate-ai-btn');
    const mergePrompt = document.getElementById('ai-merge-prompt');
    const mergeReplaceBtn = document.getElementById('ai-merge-replace-btn');
    const mergeAppendBtn = document.getElementById('ai-merge-append-btn');
    const mergeDismissBtn = document.getElementById('ai-merge-dismiss-btn');
    const aiStatus = document.getElementById('ai-copilot-status');
    const aiSourceInput = document.getElementById('ai-source-input');
    const aiSourceBadge = document.getElementById('ai-copilot-source-badge');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const weightInput = document.querySelector('input[name="recorded_weight_kg"]');
    const tempInput = document.querySelector('input[name="temperature_c"]');
    const shorthandInput = document.querySelector('textarea[name="shorthand_notes"]');
    const soapS = document.querySelector('textarea[name="soap_subjective"]');
    const soapO = document.querySelector('textarea[name="soap_objective"]');
    const soapA = document.querySelector('textarea[name="soap_assessment"]');
    const soapP = document.querySelector('textarea[name="soap_plan"]');
    const safetyInput = document.querySelector('input[name="safety_warnings"]');
    const dietInput = document.querySelector('input[name="care_plan_diet"]');
    const initialSubjective = soapS ? soapS.value.trim() : '';

    let pendingAiDraft = null;

    function hasManualDraftContent() {
        const textModified = [soapO, soapA, soapP, safetyInput, dietInput].some(el => el && el.value.trim() !== '')
            || (soapS && soapS.value.trim() !== initialSubjective);
        const rxModified = rxContainer ? Array.from(rxContainer.querySelectorAll('.js-rx-row input')).some(i => i.value.trim() !== '') : false;
        const tasksModified = tasksContainer ? Array.from(tasksContainer.querySelectorAll('.js-task-row input[name$="[task_text]"]')).some(i => i.value.trim() !== '') : false;
        const flagsModified = flagsContainer ? Array.from(flagsContainer.querySelectorAll('.js-flag-row input')).some(i => i.value.trim() !== '') : false;

        return textModified || rxModified || tasksModified || flagsModified;
    }

    function appendRxDataRow(item) {
        appendFromTemplate(rxContainer, rxTemplate, rxIndex++);
        const row = rxContainer?.lastElementChild;
        if (!row) return;
        const map = { medicine: item.medicine, dosage: item.dosage, frequency: item.frequency, duration: item.duration, notes: item.notes };
        Object.entries(map).forEach(([key, val]) => {
            const input = row.querySelector(`input[name$="[${key}]"]`);
            if (input) input.value = val || '';
        });
    }

    function appendTaskDataRow(task) {
        appendFromTemplate(tasksContainer, taskTemplate, taskIndex++);
        const row = tasksContainer?.lastElementChild;
        if (!row) return;
        const select = row.querySelector('select[name$="[time_of_day]"]');
        const input = row.querySelector('input[name$="[task_text]"]');
        if (select && task.time_of_day) select.value = task.time_of_day;
        if (input) input.value = task.task_text || '';
    }

    function appendFlagDataRow(text) {
        appendFromTemplate(flagsContainer, flagTemplate, null);
        const row = flagsContainer?.lastElementChild;
        const input = row?.querySelector('input[name="care_plan_red_flags[]"]');
        if (input) input.value = text || '';
    }

    function applyAiDraft(draft, mode) {
        if (!draft) return;

        const fields = [
            [soapS, draft.soap_subjective, soapS && (soapS.value.trim() === '' || soapS.value.trim() === initialSubjective)],
            [soapO, draft.soap_objective, soapO && soapO.value.trim() === ''],
            [soapA, draft.soap_assessment, soapA && soapA.value.trim() === ''],
            [soapP, draft.soap_plan, soapP && soapP.value.trim() === ''],
            [safetyInput, draft.safety_warnings, safetyInput && safetyInput.value.trim() === ''],
            [dietInput, draft.diet_and_hydration, dietInput && dietInput.value.trim() === ''],
        ];

        fields.forEach(([el, val, isBlank]) => {
            if (!el || !val) return;
            if (mode === 'replace' || isBlank) {
                el.value = val;
            }
        });

        if (careDaysInput && draft.care_plan_days && (mode === 'replace' || !hasManualDraftContent())) {
            careDaysInput.value = String(draft.care_plan_days);
        }

        if (mode === 'replace') {
            if (rxContainer) rxContainer.innerHTML = '';
            if (tasksContainer) tasksContainer.innerHTML = '';
            if (flagsContainer) flagsContainer.innerHTML = '';
        } else {
            // Strip blank starter rows before appending AI rows
            tasksContainer?.querySelectorAll('.js-task-row').forEach(row => {
                const txt = row.querySelector('input[name$="[task_text]"]');
                if (txt && txt.value.trim() === '') row.remove();
            });
            flagsContainer?.querySelectorAll('.js-flag-row').forEach(row => {
                const txt = row.querySelector('input');
                if (txt && txt.value.trim() === '') row.remove();
            });
        }

        (draft.rx_items || []).forEach(appendRxDataRow);
        (draft.care_plan_tasks || []).forEach(appendTaskDataRow);
        (draft.red_flags || []).forEach(appendFlagDataRow);

        if (aiSourceInput && draft.source) aiSourceInput.value = draft.source;
        if (aiSourceBadge && draft.source_label) {
            aiSourceBadge.textContent = draft.source_label;
            aiSourceBadge.classList.remove('d-none');
        }
        if (mergePrompt) mergePrompt.classList.add('d-none');
        if (aiStatus) {
            aiStatus.classList.remove('d-none');
            aiStatus.style.color = 'var(--ps-pine)';
            aiStatus.textContent = `AI draft applied (${draft.source_label || 'Clinical Fallback Engine'}). Review and edit before signing.`;
        }
        pendingAiDraft = null;
    }

    async function fetchCopilotDraft(regenerate) {
        if (!draftAiBtn) return;
        draftAiBtn.disabled = true;
        if (regenerateAiBtn) regenerateAiBtn.disabled = true;
        try {
            const response = await fetch(draftAiBtn.dataset.aiSoapUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    shorthand_notes: shorthandInput ? shorthandInput.value : '',
                    recorded_weight_kg: weightInput ? weightInput.value : null,
                    temperature_c: tempInput ? tempInput.value : null,
                    regenerate: regenerate,
                }),
            });

            const draft = await response.json();
            if (!response.ok) {
                if (aiStatus) {
                    aiStatus.classList.remove('d-none');
                    aiStatus.style.color = 'var(--ps-crimson)';
                    aiStatus.textContent = draft.message || 'Could not draft AI clinical note.';
                }
                return;
            }

            if (regenerateAiBtn) regenerateAiBtn.classList.remove('d-none');

            if (hasManualDraftContent()) {
                pendingAiDraft = draft;
                if (mergePrompt) mergePrompt.classList.remove('d-none');
            } else {
                applyAiDraft(draft, 'replace');
            }
        } catch (_err) {
            if (aiStatus) {
                aiStatus.classList.remove('d-none');
                aiStatus.style.color = 'var(--ps-crimson)';
                aiStatus.textContent = 'Unable to reach AI Clinical Copilot right now.';
            }
        } finally {
            draftAiBtn.disabled = false;
            if (regenerateAiBtn) regenerateAiBtn.disabled = false;
        }
    }

    if (draftAiBtn) draftAiBtn.addEventListener('click', () => fetchCopilotDraft(false));
    if (regenerateAiBtn) regenerateAiBtn.addEventListener('click', () => fetchCopilotDraft(true));
    if (mergeReplaceBtn) mergeReplaceBtn.addEventListener('click', () => applyAiDraft(pendingAiDraft, 'replace'));
    if (mergeAppendBtn) mergeAppendBtn.addEventListener('click', () => applyAiDraft(pendingAiDraft, 'append'));
    if (mergeDismissBtn) {
        mergeDismissBtn.addEventListener('click', function () {
            pendingAiDraft = null;
            if (mergePrompt) mergePrompt.classList.add('d-none');
        });
    }
});
</script>
@endpush
