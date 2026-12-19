@extends('layouts.portal')

@section('title', $pet->name.' — Pet Passport')

@section('portal_content')
<div class="mb-3">
    <a href="{{ route('owner.pets.index') }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">
        ← Back to Pet Passports
    </a>
</div>

<div class="ps-frame p-4 mb-4">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            @if($pet->photoUrl())
                <img src="{{ $pet->photoUrl() }}" alt="{{ $pet->name }}" style="width:84px;height:84px;object-fit:cover;border-radius:12px;border:1px solid rgba(20,49,41,0.14);">
            @else
                <div class="ps-monogram" style="width:84px;height:84px;font-size:2rem;">{{ $pet->monogram() }}</div>
            @endif
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h1 class="ps-serif fs-2 mb-0">{{ $pet->name }}</h1>
                    <span class="ps-tag ps-tag-pine">{{ $pet->species }}</span>
                    @if($pet->neutered)
                        <span class="ps-tag ps-tag-sand">Neutered</span>
                    @endif
                </div>
                <div class="small ps-muted">
                    {{ $pet->breed }} · {{ $pet->gender }} · {{ $pet->age_months }} months · {{ $pet->weight_kg }} kg
                    @if($pet->dob) · DOB: {{ $pet->dob->format('d M Y') }} @endif
                </div>
                <div class="small mt-1">
                    @if($pet->microchip_no)
                        <span class="ps-muted me-3">Microchip: <strong>{{ $pet->microchip_no }}</strong></span>
                    @endif
                    @if($pet->allergies)
                        <span class="ps-tag ps-tag-crimson">Allergy: {{ $pet->allergies }}</span>
                    @else
                        <span class="ps-muted">No recorded allergies</span>
                    @endif
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('owner.pets.destroy', $pet) }}" class="js-confirm-delete-pet" data-confirm-message="Delete or archive {{ $pet->name }}? Pets with clinical history are safely archived.">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm ps-btn-outline text-danger">
                {{ $pet->hasClinicalOrBillingHistory() ? 'Archive Pet' : 'Delete Pet' }}
            </button>
        </form>
    </div>
</div>

@if($followUpReminder)
    <x-follow-up-banner :reminder="$followUpReminder" />
@endif

{{-- Due / Overdue Preventive Alerts Card --}}
@if($overdueRecords->isNotEmpty() || $dueSoonRecords->isNotEmpty())
    <div class="ps-frame p-4 mb-4" style="border-color:{{ $overdueRecords->isNotEmpty() ? 'rgba(166,50,40,0.32)' : 'rgba(201,123,36,0.35)' }};">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <span class="ps-tag {{ $overdueRecords->isNotEmpty() ? 'ps-tag-crimson' : 'ps-tag-ochre' }} mb-1">PREVENTIVE COUNTDOWN</span>
                <h2 class="ps-serif fs-4 mb-0">Due / Overdue Preventive Alerts</h2>
            </div>
            <div class="small ps-muted">
                {{ $overdueRecords->count() }} overdue · {{ $dueSoonRecords->count() }} due within 14 days
            </div>
        </div>

        <div class="d-grid gap-2">
            @foreach($overdueRecords->concat($dueSoonRecords) as $alert)
                @php
                    $isOverdueAlert = $alert->isOverdue();
                @endphp
                <div class="p-3 rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:{{ $isOverdueAlert ? 'var(--ps-crimson-tint)' : 'var(--ps-ochre-tint)' }};border:1px solid {{ $isOverdueAlert ? 'rgba(166,50,40,0.22)' : 'rgba(201,123,36,0.25)' }};">
                    <div>
                        <strong style="color:{{ $isOverdueAlert ? 'var(--ps-crimson)' : 'var(--ps-ink)' }};">{{ $alert->item_name }}</strong>
                        <span class="ps-tag ps-tag-sand ms-1">{{ $alert->care_type }}</span>
                        <div class="small ps-muted mt-1">
                            Next due: {{ $alert->next_due_date->format('d M Y') }} · {{ $alert->loggedByLabel() }}
                        </div>
                    </div>
                    <span class="ps-tag {{ $alert->countdownBadgeClass() }}">{{ $alert->countdownLabel() }}</span>
                </div>
            @endforeach
        </div>
    </div>
@endif

{{-- Longitudinal Weight Trend Chart --}}
<x-weight-trend-chart :points="$weightPoints" />

{{-- Unified Reverse-Chronological Medical Timeline & Preventive Care --}}
<x-unified-medical-timeline
    :entries="$timelineEntries"
    :filter="$timelineFilter"
    :allow-preventive-actions="true"
    :care-types="$careTypes"
    :pet="$pet"
/>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="ps-frame p-4">
            <h2 class="ps-serif fs-4 mb-3">Edit Pet Passport</h2>
            <form method="POST" action="{{ route('owner.pets.update', $pet) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Pet Name</label>
                        <input type="text" name="name" value="{{ old('name', $pet->name) }}" required class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Species</label>
                        <select name="species" class="form-select" required>
                            @foreach($speciesList as $sp)
                                <option value="{{ $sp }}" @selected(old('species', $pet->species) === $sp)>{{ $sp }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Breed</label>
                        <input type="text" name="breed" value="{{ old('breed', $pet->breed) }}" required class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Gender</label>
                        <select name="gender" class="form-select" required>
                            @foreach($genders as $g)
                                <option value="{{ $g }}" @selected(old('gender', $pet->gender) === $g)>{{ $g }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Date of Birth</label>
                        <input type="date" name="dob" value="{{ old('dob', $pet->dob?->format('Y-m-d')) }}" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Age (Months)</label>
                        <input type="number" name="age_months" value="{{ old('age_months', $pet->age_months) }}" min="0" max="360" required class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Weight (kg)</label>
                        <input type="number" name="weight_kg" value="{{ old('weight_kg', $pet->weight_kg) }}" step="0.01" min="0.05" max="150" required class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Microchip No. (Optional)</label>
                        <input type="text" name="microchip_no" value="{{ old('microchip_no', $pet->microchip_no) }}" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Known Allergies</label>
                        <input type="text" name="allergies" value="{{ old('allergies', $pet->allergies) }}" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Replace Photo (JPG / PNG / WebP, max 2 MB)</label>
                        <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" class="form-control form-control-sm">
                    </div>
                    @if($pet->photo_path)
                        <div class="col-12">
                            <div class="form-check">
                                <input type="checkbox" name="remove_photo" value="1" id="remove-photo" class="form-check-input">
                                <label class="form-check-label small" for="remove-photo">Remove existing photo (revert to monogram fallback)</label>
                            </div>
                        </div>
                    @endif
                    <div class="col-12">
                        <div class="form-check">
                            <input type="checkbox" name="neutered" value="1" id="edit-neutered" class="form-check-input" @checked(old('neutered', $pet->neutered))>
                            <label class="form-check-label small" for="edit-neutered">Spayed / Neutered</label>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn ps-btn-pine px-4">Save Pet Passport Changes</button>
            </form>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="ps-frame p-4 mb-3">
            <h2 class="ps-serif fs-4 mb-2">Archiving &amp; Safety</h2>
            <p class="small ps-muted mb-3">
                If {{ $pet->name }} has zero Appointments or Medical Records, deleting removes the record permanently. Once clinical or billing history exists, deleting safely archives {{ $pet->name }} so Invoices and Prescriptions remain intact.
            </p>
            <form method="POST" action="{{ route('owner.pets.destroy', $pet) }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="archive" value="1">
                <button type="submit" class="btn btn-sm ps-btn-outline w-100">Archive {{ $pet->name }} Now (Keep Restorable)</button>
            </form>
        </div>

        {{-- Workflow 2: Pet Safety & Bangladesh Vaccine Advisor --}}
        <div class="ps-frame p-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <span class="ps-tag ps-tag-pine mb-1">GEMINI AI CLINICAL ADVISOR</span>
                    <h3 class="ps-serif fs-5 mb-0">Pet Safety &amp; Vaccine Advisor</h3>
                </div>
            </div>
            <p class="small ps-muted mb-3">
                Check foods, household plants, human medicines, or Bangladesh immunization schedules grounded in {{ $pet->name }}'s species ({{ $pet->species }}), weight ({{ $pet->weight_kg }} kg), and allergies. Results cache for 30 days.
            </p>

            <div class="d-grid gap-2 mb-3">
                <div>
                    <label class="form-label small fw-semibold mb-1">Topic</label>
                    <select id="ai-advisor-topic" class="form-select form-select-sm">
                        <option value="food_plant_medicine">Toxic Foods, Plants &amp; Human Medicines</option>
                        <option value="vaccine_schedule">Bangladesh Vaccine &amp; Preventive Schedule</option>
                    </select>
                </div>
                <div>
                    <label class="form-label small fw-semibold mb-1">Question or Item</label>
                    <input type="text" id="ai-advisor-query" class="form-control form-control-sm" placeholder="e.g. Paracetamol / Napa, Lily flower, Boiled chicken, Rabies booster">
                </div>
                <div class="d-flex flex-wrap gap-1">
                    <button type="button" class="btn btn-sm ps-btn-outline js-advisor-chip" data-topic="food_plant_medicine" data-query="Paracetamol / Napa">Napa / Paracetamol</button>
                    <button type="button" class="btn btn-sm ps-btn-outline js-advisor-chip" data-topic="food_plant_medicine" data-query="Boiled chicken without spices">Boiled Chicken</button>
                    <button type="button" class="btn btn-sm ps-btn-outline js-advisor-chip" data-topic="vaccine_schedule" data-query="Bangladesh core vaccination schedule">Bangladesh Vaccine Schedule</button>
                </div>
                <button type="button" id="ai-advisor-submit" data-advisor-url="{{ route('owner.pets.ai-advisor', $pet) }}" class="btn btn-sm ps-btn-pine">
                    <i class="bi bi-shield-check me-1"></i>Ask Pet Safety Advisor
                </button>
            </div>

            <div id="ai-advisor-result" class="d-none"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-confirm-delete-pet').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            const msg = form.dataset.confirmMessage || 'Delete or archive this pet?';
            if (!window.confirm(msg)) {
                event.preventDefault();
            }
        });
    });

    const topicSelect = document.getElementById('ai-advisor-topic');
    const queryInput = document.getElementById('ai-advisor-query');
    const submitBtn = document.getElementById('ai-advisor-submit');
    const resultBox = document.getElementById('ai-advisor-result');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const esc = window.petshashtoEscapeHtml;

    document.querySelectorAll('.js-advisor-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            if (topicSelect) topicSelect.value = chip.dataset.topic || 'food_plant_medicine';
            if (queryInput) queryInput.value = chip.dataset.query || '';
        });
    });

    if (submitBtn && resultBox) {
        submitBtn.addEventListener('click', async function () {
            const query = queryInput ? queryInput.value.trim() : '';
            if (query.length < 2) {
                resultBox.classList.remove('d-none');
                resultBox.innerHTML = '<div class="small fw-semibold" style="color:var(--ps-crimson);">Please enter a food, plant, medicine, or vaccine question.</div>';
                return;
            }

            submitBtn.disabled = true;
            try {
                const res = await fetch(submitBtn.dataset.advisorUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        topic: topicSelect ? topicSelect.value : 'food_plant_medicine',
                        query: query,
                    }),
                });
                const data = await res.json();
                resultBox.classList.remove('d-none');

                if (!res.ok) {
                    resultBox.innerHTML = '<div class="small fw-semibold" style="color:var(--ps-crimson);">' + esc(data.message || 'Unable to check safety right now.') + '</div>';
                    return;
                }

                const badgeCls = data.verdict_badge === 'TOXIC / DANGER'
                    ? 'ps-tag-crimson'
                    : (data.verdict_badge === 'CAUTION' ? 'ps-tag-ochre' : 'ps-tag-pine');
                const cacheTag = data.cached ? '<span class="ps-tag ps-tag-sand ms-1">30-Day Cache Hit</span>' : '';
                const listHtml = (data.safe_guidance || []).map(item => '<li>' + esc(item) + '</li>').join('');

                resultBox.innerHTML = `
                    <div class="p-3 rounded-3 small" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-2">
                            <span class="ps-tag ${badgeCls}">${esc(data.verdict_badge)}</span>
                            <div><span class="ps-tag ps-tag-pine">${esc(data.source_label)}</span>${cacheTag}</div>
                        </div>
                        <div class="fw-bold mb-1">${esc(data.title)}</div>
                        <p class="ps-muted mb-2">${esc(data.species_explanation)}</p>
                        <ul class="ps-3 mb-2">${listHtml}</ul>
                        <div class="p-2 rounded-3" style="background:var(--ps-ochre-tint);color:var(--ps-ink);">
                            <strong>Clinical Guidance:</strong> ${esc(data.emergency_note)}
                        </div>
                    </div>
                `;
            } catch (_err) {
                resultBox.classList.remove('d-none');
                resultBox.innerHTML = '<div class="small fw-semibold" style="color:var(--ps-crimson);">Unable to reach Pet Safety Advisor right now.</div>';
            } finally {
                submitBtn.disabled = false;
            }
        });
    }
});
</script>
@endpush
