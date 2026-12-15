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

        <form method="POST" action="{{ route('owner.pets.destroy', $pet) }}" onsubmit="return confirm('Delete or archive {{ addslashes($pet->name) }}? Pets with clinical history are safely archived.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm ps-btn-outline text-danger">
                {{ $pet->hasClinicalOrBillingHistory() ? 'Archive Pet' : 'Delete Pet' }}
            </button>
        </form>
    </div>
</div>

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

{{-- Preventive Care Tracking (+ Log Preventive Record & History List) --}}
<div class="ps-frame p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="ps-serif fs-4 mb-0">Preventive Records ({{ $preventiveRecords->count() }})</h2>
            <div class="small ps-muted">Track vaccinations, deworming, and flea/tick treatments. Veterinarian-logged records stay read-only.</div>
        </div>
    </div>

    <details class="p-3 rounded-3 mb-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);" @if($errors->hasAny(['care_type', 'item_name', 'administered_date', 'next_due_date', 'batch_no', 'notes'])) open @endif>
        <summary class="small fw-semibold" style="cursor:pointer;color:var(--ps-pine);">
            + Log Preventive Record
        </summary>
        <form method="POST" action="{{ route('owner.pets.preventive-records.store', $pet) }}" class="mt-3">
            @csrf
            <x-preventive-record-fields :care-types="$careTypes" :use-old-input="true" submit-label="Save Preventive Record" />
        </form>
    </details>

    @if($preventiveRecords->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No Preventive Records logged yet for {{ $pet->name }}. Use "+ Log Preventive Record" above to record vaccines, deworming, or flea/tick doses.
        </div>
    @else
        <div class="d-grid gap-2">
            @foreach($preventiveRecords as $record)
                <div class="p-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <strong>{{ $record->item_name }}</strong>
                                <span class="ps-tag ps-tag-sand">{{ $record->care_type }}</span>
                                <span class="ps-tag {{ $record->countdownBadgeClass() }}">{{ $record->countdownLabel() }}</span>
                                <span class="ps-tag {{ $record->isVetLogged() ? 'ps-tag-pine' : 'ps-tag-sand' }}">
                                    @if($record->isVetLogged())
                                        <i class="bi bi-patch-check-fill me-1"></i>
                                    @endif
                                    {{ $record->loggedByLabel() }}
                                </span>
                            </div>
                            <div class="small ps-muted">
                                Administered: {{ $record->administered_date->format('d M Y') }}
                                · Next due: {{ $record->next_due_date->format('d M Y') }}
                                @if($record->batch_no) · Batch: {{ $record->batch_no }} @endif
                            </div>
                            @if($record->notes)
                                <div class="small mt-1">{{ $record->notes }}</div>
                            @endif
                        </div>

                        @if(! $record->isVetLogged())
                            <form method="POST" action="{{ route('owner.preventive-records.destroy', $record) }}" onsubmit="return confirm('Delete this self-logged Preventive Record?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm ps-btn-outline text-danger">Delete</button>
                            </form>
                        @endif
                    </div>

                    @if(! $record->isVetLogged())
                        <details class="mt-2 pt-2 border-top" style="border-color:rgba(20,49,41,0.1) !important;">
                            <summary class="small fw-semibold" style="cursor:pointer;color:var(--ps-pine);">Edit Entry</summary>
                            <form method="POST" action="{{ route('owner.preventive-records.update', $record) }}" class="mt-2">
                                @csrf
                                @method('PUT')
                                <x-preventive-record-fields :care-types="$careTypes" :record="$record" submit-label="Update Record" />
                            </form>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>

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

        <div class="ps-frame p-4" style="background:var(--ps-canvas);">
            <h3 class="ps-serif fs-5 mb-2">Phase 1 Modules on This Passport</h3>
            <ul class="small ps-muted mb-0 ps-3">
                <li>Unified Reverse-Chronological Medical Timeline &amp; Weight Chart (Ticket 09)</li>
                <li>Pet Safety &amp; Bangladesh Vaccine Advisor (Ticket 10)</li>
            </ul>
        </div>
    </div>
</div>
@endsection
