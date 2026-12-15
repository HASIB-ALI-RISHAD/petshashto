@extends('layouts.app')

@section('title', 'Digital Prescription — '.$appointment->booking_code)

@section('content')
<div class="container py-4" style="max-width:880px;">
    @php
        $user = auth()->user();
        $backRoute = match ($user->role) {
            'admin' => route('admin.dashboard'),
            'vet' => route('vet.appointments.show', $appointment),
            default => route('owner.appointments.index'),
        };
        $rxItems = $record->rx_items ?? [];
        $redFlags = $record->care_plan_red_flags ?? [];
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <a href="{{ $backRoute }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">
            ← Back to {{ $user->role === 'vet' ? 'Consultation Room' : 'Appointments' }}
        </a>
        <button type="button" onclick="window.print()" class="btn btn-sm ps-btn-pine px-3">
            <i class="bi bi-printer me-1"></i>Print Digital Prescription
        </button>
    </div>

    <div class="ps-frame p-4 p-lg-5">
        {{-- Header: Botanical Clinical Atelier letterhead (zero regulatory licensing text) --}}
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 pb-4 mb-4 border-bottom" style="border-color:rgba(20,49,41,0.14) !important;">
            <div>
                <div class="ps-serif fs-3 fw-semibold" style="color:var(--ps-pine);">petshashto · Digital Prescription</div>
                @if($vetProfile)
                    <div class="fw-semibold">{{ $vetUser->name }} · {{ $vetProfile->degree }}</div>
                    <div class="small ps-muted">{{ $vetProfile->specialty }}</div>
                    <div class="small ps-muted">{{ $vetProfile->clinic_name }} — {{ $vetProfile->clinic_address }}, {{ $vetProfile->thana_area }}, {{ $vetProfile->district }}</div>
                @endif
            </div>
            <div class="text-md-end small">
                <div class="fw-bold fs-6">{{ $appointment->booking_code }}</div>
                <div class="ps-muted">Signed: {{ $record->vet_signed_at?->format('d M Y h:i A') }}</div>
                @if($record->amended_at)
                    <span class="ps-tag ps-tag-ochre mt-1">Amended {{ $record->amended_at->format('d M Y h:i A') }}</span>
                @else
                    <span class="ps-tag ps-tag-pine mt-1">Verified Consultation</span>
                @endif
                @if($record->ai_source)
                    <div class="no-print mt-1">
                        <span class="ps-tag ps-tag-sand">{{ $record->ai_source === 'gemini' ? 'Gemini AI Copilot' : 'Clinical Fallback Engine Copilot' }}</span>
                    </div>
                @endif
            </div>
        </div>

        {{-- Patient & Vitals Strip --}}
        <div class="p-3 rounded-3 mb-4 small" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            <div class="row g-2">
                <div class="col-md-4">
                    <div class="ps-muted">Pet Passport</div>
                    <strong>{{ $pet->name }}</strong>
                    @if($pet->trashed())
                        <span class="ps-tag ps-tag-sand ms-1">(Archived)</span>
                    @endif
                    <div class="ps-muted">{{ $pet->species }} · {{ $pet->breed }} · {{ $pet->gender }}</div>
                </div>
                <div class="col-md-4">
                    <div class="ps-muted">Pet Parent</div>
                    <strong>{{ $appointment->owner?->name }}</strong>
                    <div class="ps-muted">{{ $appointment->consultModeLabel() }}</div>
                </div>
                <div class="col-md-4">
                    <div class="ps-muted">Recorded Vitals</div>
                    <strong>
                        Weight: {{ $record->recorded_weight_kg ? $record->recorded_weight_kg.' kg' : $pet->weight_kg.' kg' }}
                        @if($record->temperature_c)
                            · Temp: {{ $record->temperature_c }} °C
                        @endif
                    </strong>
                    @if($record->follow_up_date)
                        <div class="ps-muted">Follow-Up: {{ $record->follow_up_date->format('D, d M Y') }}</div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Allergy & Drug Safety Banner --}}
        @if($pet->allergies || $record->safety_warnings)
            <div class="p-3 rounded-3 mb-4 small" style="background:var(--ps-crimson-tint);color:var(--ps-crimson);border:1px solid rgba(166,50,40,0.22);">
                @if($pet->allergies)
                    <div><strong>Recorded Allergies:</strong> {{ $pet->allergies }}</div>
                @endif
                @if($record->safety_warnings)
                    <div><strong>Drug Safety &amp; Contraindications:</strong> {{ $record->safety_warnings }}</div>
                @endif
            </div>
        @endif

        {{-- Medications (5-Column Digital Rx Table or Wellness Zero-Rx Note) --}}
        <h2 class="ps-serif fs-4 mb-2">Medications (Rx)</h2>
        @if(count($rxItems) === 0)
            <div class="p-3 rounded-3 small ps-muted mb-4" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                No systemic medications prescribed (supportive care / wellness or preventive immunization visit).
            </div>
        @else
            <div class="table-responsive mb-4">
                <table class="table table-sm align-middle small mb-0">
                    <thead>
                        <tr class="ps-muted">
                            <th>Medicine Name</th>
                            <th>Dosage</th>
                            <th>Frequency</th>
                            <th>Duration</th>
                            <th>Instructions / Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rxItems as $item)
                            <tr>
                                <td class="fw-semibold" style="color:var(--ps-pine);">{{ $item['medicine'] ?? '' }}</td>
                                <td>{{ ($item['dosage'] ?? '') !== '' ? $item['dosage'] : '—' }}</td>
                                <td>{{ ($item['frequency'] ?? '') !== '' ? $item['frequency'] : '—' }}</td>
                                <td>{{ ($item['duration'] ?? '') !== '' ? $item['duration'] : '—' }}</td>
                                <td class="ps-muted">{{ ($item['notes'] ?? '') !== '' ? $item['notes'] : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- SOAP Assessment & Plan --}}
        <h2 class="ps-serif fs-4 mb-2">Clinical SOAP Summary</h2>
        <div class="row g-3 small mb-4">
            <div class="col-md-6">
                <div class="p-3 rounded-3 h-100" style="background:var(--ps-canvas);">
                    <div class="fw-bold text-uppercase ps-muted mb-1" style="font-size:0.7rem;">Subjective &amp; Objective</div>
                    <div><strong>S:</strong> {{ $record->soap_subjective }}</div>
                    <div class="mt-1"><strong>O:</strong> {{ $record->soap_objective }}</div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="p-3 rounded-3 h-100" style="background:var(--ps-canvas);">
                    <div class="fw-bold text-uppercase ps-muted mb-1" style="font-size:0.7rem;">Assessment &amp; Plan</div>
                    <div><strong>A:</strong> {{ $record->soap_assessment }}</div>
                    <div class="mt-1"><strong>P:</strong> {{ $record->soap_plan }}</div>
                </div>
            </div>
        </div>

        {{-- Care Plan --}}
        <h2 class="ps-serif fs-4 mb-2">{{ $record->care_plan_days }}-Day Home Care Plan</h2>
        <div class="p-3 rounded-3 small mb-3" style="background:var(--ps-sage-tint);border:1px solid rgba(20,49,41,0.14);">
            @foreach($groupedTasks as $timeBucket => $bucketTasks)
                @if($bucketTasks->isNotEmpty())
                    <div class="mb-2">
                        <strong style="color:var(--ps-pine);">{{ $timeBucket }}:</strong>
                        <ul class="mb-1 ps-3">
                            @foreach($bucketTasks as $task)
                                <li>{{ $task->task_text }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach

            @if($record->care_plan_diet)
                <div class="mt-2"><strong>Diet &amp; Hydration:</strong> {{ $record->care_plan_diet }}</div>
            @endif
        </div>

        @if(count($redFlags) > 0)
            <div class="p-3 rounded-3 small" style="background:var(--ps-ochre-tint);border:1px solid rgba(201,123,36,0.28);">
                <strong>Red-Flag Warning Signs (Contact Veterinarian Immediately):</strong>
                <ul class="mb-0 ps-3 mt-1">
                    @foreach($redFlags as $flag)
                        <li>{{ $flag }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>
@endsection
