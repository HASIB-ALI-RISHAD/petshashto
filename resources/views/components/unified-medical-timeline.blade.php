@props([
    'entries',
    'filter' => 'all',
    'allowPreventiveActions' => false,
    'careTypes' => [],
    'pet' => null,
    'compact' => false,
    'currentAppointmentId' => null,
])

@php
    $headingTag = $compact ? 'h3' : 'h2';
    $headingClass = $compact ? 'ps-serif fs-5 mb-0' : 'ps-serif fs-4 mb-0';
@endphp

<div id="medical-timeline" class="ps-frame {{ $compact ? 'p-3' : 'p-4 mb-4' }}" data-timeline-loaded="{{ $filter }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="ps-tag ps-tag-pine mb-1">UNIFIED MEDICAL TIMELINE</span>
            <{{ $headingTag }} class="{{ $headingClass }}">
                Medical History &amp; Preventive Care ({{ $entries->count() }})
            </{{ $headingTag }}>
            @if(! $compact)
                <div class="small ps-muted">
                    Reverse-chronological feed of completed Consultations and Preventive Records. Veterinarian-logged records stay read-only.
                </div>
            @endif
        </div>

        <div class="d-flex flex-wrap gap-1" role="group" aria-label="Filter Unified Medical Timeline">
            <a href="{{ request()->fullUrlWithQuery(['timeline' => 'all']) }}#medical-timeline"
               class="btn btn-sm js-timeline-pill {{ $filter === 'all' ? 'ps-btn-pine' : 'ps-btn-outline' }}"
               data-timeline-target="all">
                All
            </a>
            <a href="{{ request()->fullUrlWithQuery(['timeline' => 'consultations']) }}#medical-timeline"
               class="btn btn-sm js-timeline-pill {{ $filter === 'consultations' ? 'ps-btn-pine' : 'ps-btn-outline' }}"
               data-timeline-target="consultations">
                Consultations
            </a>
            <a href="{{ request()->fullUrlWithQuery(['timeline' => 'preventive']) }}#medical-timeline"
               class="btn btn-sm js-timeline-pill {{ $filter === 'preventive' ? 'ps-btn-pine' : 'ps-btn-outline' }}"
               data-timeline-target="preventive">
                Preventive Care
            </a>
        </div>
    </div>

    @if($allowPreventiveActions && $pet)
        <details class="p-3 rounded-3 mb-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);" @if($errors->hasAny(['care_type', 'item_name', 'administered_date', 'next_due_date', 'batch_no', 'notes'])) open @endif>
            <summary class="small fw-semibold" style="cursor:pointer;color:var(--ps-pine);">
                + Log Preventive Record
            </summary>
            <form method="POST" action="{{ route('owner.pets.preventive-records.store', $pet) }}" class="mt-3">
                @csrf
                <x-preventive-record-fields :care-types="$careTypes" :use-old-input="true" submit-label="Save Preventive Record" />
            </form>
        </details>
    @endif

    @if($entries->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No matching medical history or Preventive Care entries found for this filter.
        </div>
    @else
        <div class="d-grid gap-2 js-timeline-list">
            @foreach($entries as $entry)
                @if($entry['type'] === 'consultation')
                    @php
                        $consult = $entry['record'];
                        $vetUser = $consult->vet;
                        $clinicName = $vetUser?->vetProfile?->clinic_name;
                        $isCurrentVisit = $currentAppointmentId !== null && (int) $consult->appointment_id === (int) $currentAppointmentId;
                    @endphp
                    <div class="p-3 rounded-3 js-timeline-entry" data-entry-type="consultation" style="background:var(--ps-sage-tint);border:1px solid rgba(20,49,41,0.16);">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="ps-tag ps-tag-pine">Consultation</span>
                                    <strong>{{ $consult->appointment?->visit_reason ?? 'Clinical Consultation' }}</strong>
                                    @if($consult->recorded_weight_kg !== null)
                                        <span class="ps-tag ps-tag-sand">{{ $consult->recorded_weight_kg }} kg</span>
                                    @endif
                                    @if($consult->temperature_c !== null)
                                        <span class="ps-tag ps-tag-sand">{{ $consult->temperature_c }} °C</span>
                                    @endif
                                    @if($isCurrentVisit)
                                        <span class="ps-tag ps-tag-ochre">Current Visit</span>
                                    @endif
                                </div>

                                <div class="small ps-muted">
                                    {{ $consult->vet_signed_at?->format('d M Y') }}
                                    · {{ $vetUser?->name ?? 'Attending Veterinarian' }}
                                    @if($clinicName)
                                        — {{ $clinicName }}
                                    @endif
                                </div>

                                <div class="small mt-2">
                                    <div><strong>Assessment:</strong> {{ $consult->soap_assessment }}</div>
                                    <div class="ps-muted"><strong>Plan:</strong> {{ $consult->soap_plan }}</div>
                                </div>
                            </div>

                            <a href="{{ route('prescriptions.show', $consult) }}" class="btn btn-sm ps-btn-outline flex-shrink-0">
                                <i class="bi bi-file-medical me-1"></i>View Digital Rx
                            </a>
                        </div>
                    </div>
                @else
                    @php
                        $prev = $entry['record'];
                    @endphp
                    <div class="p-3 rounded-3 js-timeline-entry" data-entry-type="preventive" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="ps-tag ps-tag-sand">Preventive Care</span>
                                    <strong>{{ $prev->item_name }}</strong>
                                    <span class="ps-tag ps-tag-sand">{{ $prev->care_type }}</span>
                                    <span class="ps-tag {{ $prev->countdownBadgeClass() }}">{{ $prev->countdownLabel() }}</span>
                                    <span class="ps-tag {{ $prev->isVetLogged() ? 'ps-tag-pine' : 'ps-tag-sand' }}">
                                        @if($prev->isVetLogged())
                                            <i class="bi bi-patch-check-fill me-1"></i>
                                        @endif
                                        {{ $prev->loggedByLabel() }}
                                    </span>
                                </div>
                                <div class="small ps-muted">
                                    Administered: {{ $prev->administered_date->format('d M Y') }}
                                    · Next due: {{ $prev->next_due_date->format('d M Y') }}
                                    @if($prev->batch_no) · Batch: {{ $prev->batch_no }} @endif
                                </div>
                                @if($prev->notes)
                                    <div class="small mt-1">{{ $prev->notes }}</div>
                                @endif
                            </div>

                            @if($allowPreventiveActions && ! $prev->isVetLogged())
                                <form method="POST" action="{{ route('owner.preventive-records.destroy', $prev) }}" onsubmit="return confirm('Delete this self-logged Preventive Record?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm ps-btn-outline text-danger">Delete</button>
                                </form>
                            @endif
                        </div>

                        @if($allowPreventiveActions && ! $prev->isVetLogged())
                            <details class="mt-2 pt-2 border-top" style="border-color:rgba(20,49,41,0.1) !important;">
                                <summary class="small fw-semibold" style="cursor:pointer;color:var(--ps-pine);">Edit Entry</summary>
                                <form method="POST" action="{{ route('owner.preventive-records.update', $prev) }}" class="mt-2">
                                    @csrf
                                    @method('PUT')
                                    <x-preventive-record-fields :care-types="$careTypes" :record="$prev" submit-label="Update Record" />
                                </form>
                            </details>
                        @endif
                    </div>
                @endif
            @endforeach
        </div>

        <div class="p-3 rounded-3 small ps-muted d-none js-timeline-empty-filtered" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No entries match the selected filter.
        </div>
    @endif
</div>
