@extends('layouts.portal')

@section('title', 'Overview — Pet Parent Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">PET PARENT OVERVIEW</span>
        <h1 class="ps-serif fs-2 mb-0">Welcome, {{ $user->name }}</h1>
    </div>
    <a href="{{ route('owner.pets.index') }}" class="btn btn-sm ps-btn-pine px-3">+ Add Pet Passport</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Active Pet Passports</div>
            <div class="ps-serif fs-2">{{ $pets->count() }}</div>
            <div class="small fw-semibold" style="color:var(--ps-pine);">Ready for care &amp; booking</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Archived Pets</div>
            <div class="ps-serif fs-2">{{ $archivedPets->count() }}</div>
            <div class="small ps-muted">Restorable anytime</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Home District</div>
            <div class="ps-serif fs-2">{{ $user->district }}</div>
            <div class="small ps-muted">{{ $user->thana_area ?? 'Bangladesh' }}</div>
        </div>
    </div>
</div>

{{-- Follow-Up Reminder Banners --}}
@if($followUpReminders->isNotEmpty())
    <div class="mb-4">
        @foreach($followUpReminders as $reminder)
            <x-follow-up-banner :reminder="$reminder" />
        @endforeach
    </div>
@endif

{{-- Active Care Plan Today Widget --}}
@if($activeCarePlans->isNotEmpty())
    <div class="ps-frame p-4 mb-4" style="border-color:rgba(20,49,41,0.2);">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <span class="ps-tag ps-tag-pine mb-1">POST-VISIT CARE PLAN</span>
                <h2 class="ps-serif fs-4 mb-0">Active Care Plan Today</h2>
            </div>
            <a href="{{ route('owner.care-plans.index') }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">Open Full Checklist →</a>
        </div>

        <div class="d-grid gap-3">
            @foreach($activeCarePlans as $plan)
                @php
                    $todayDay = $plan->currentCarePlanDay();
                    $totalDays = $plan->carePlanTotalDays();
                    $todayProgress = $plan->carePlanDayProgress($todayDay);
                @endphp
                <div class="p-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <strong>{{ $plan->pet?->name }}</strong>
                            <span class="ps-tag ps-tag-pine ms-1">Day {{ $todayDay }} of {{ $totalDays }}</span>
                            <span class="small ps-muted ms-1">· {{ $plan->soap_assessment }}</span>
                        </div>
                        <div class="d-flex align-items-center gap-3 small">
                            <span class="fw-semibold js-care-progress-text" data-record-id="dash-{{ $plan->id }}" style="color:var(--ps-pine);">
                                {{ $todayProgress['completed'] }} / {{ $todayProgress['total'] }} completed ({{ $todayProgress['percent'] }}%)
                            </span>
                            <a href="{{ route('owner.care-plans.index', ['record' => $plan->id, 'day' => $todayDay]) }}" class="btn btn-sm ps-btn-outline">Open</a>
                        </div>
                    </div>

                    <div class="progress mb-3" style="height:6px;background:rgba(20,49,41,0.1);">
                        <div class="progress-bar js-care-progress-bar"
                             data-record-id="dash-{{ $plan->id }}"
                             style="width:{{ $todayProgress['percent'] }}%;background:var(--ps-pine);"
                             aria-valuenow="{{ $todayProgress['percent'] }}"
                             aria-valuemin="0"
                             aria-valuemax="100"></div>
                    </div>

                    <div class="row g-2">
                        @foreach($plan->carePlanTasks as $task)
                            @php
                                $checked = $task->isCompletedOnDay($todayDay);
                                $dashInputId = "dash-cp-{$plan->id}-t{$task->id}";
                            @endphp
                            <div class="col-md-6">
                                <div class="form-check small mb-0">
                                    <input type="checkbox"
                                           class="form-check-input js-care-checkoff"
                                           id="{{ $dashInputId }}"
                                           data-checkoff-url="{{ route('owner.care-tasks.checkoff', $task) }}"
                                           data-record-id="dash-{{ $plan->id }}"
                                           data-task-id="{{ $task->id }}"
                                           data-day="{{ $todayDay }}"
                                           @checked($checked)>
                                    <label for="{{ $dashInputId }}" class="form-check-label {{ $checked ? 'text-decoration-line-through ps-muted' : '' }}">
                                        <span class="ps-tag ps-tag-sand me-1">{{ $task->time_of_day }}</span>{{ $task->task_text }}
                                    </label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

{{-- Active Pet Passports Summary --}}
<div class="ps-frame p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="ps-serif fs-4 mb-0">Your Pet Passports</h2>
        <a href="{{ route('owner.pets.index') }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">Manage All →</a>
    </div>

    @if($pets->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            You have no active pets yet. <a href="{{ route('owner.pets.index') }}" class="fw-semibold" style="color:var(--ps-pine);">Add your first Pet Passport</a> to carry allergies, weight, and medical history across clinics.
        </div>
    @else
        <div class="row g-3">
            @foreach($pets as $pet)
                <div class="col-md-6">
                    <div class="p-3 rounded-3 d-flex align-items-center gap-3 h-100" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                        @if($pet->photoUrl())
                            <img src="{{ $pet->photoUrl() }}" alt="{{ $pet->name }}" class="ps-avatar">
                        @else
                            <div class="ps-monogram">
                                <i class="bi {{ $pet->speciesIcon() }}"></i>
                            </div>
                        @endif
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex align-items-center gap-2">
                                <strong class="text-truncate">{{ $pet->name }}</strong>
                                <span class="ps-tag ps-tag-sand">{{ $pet->species }}</span>
                            </div>
                            <div class="small ps-muted">{{ $pet->breed }} · {{ $pet->weight_kg }} kg</div>
                            @if($pet->allergies)
                                <div class="small fw-semibold" style="color:var(--ps-crimson);">Allergy: {{ $pet->allergies }}</div>
                            @endif
                        </div>
                        <a href="{{ route('owner.pets.show', $pet) }}" class="btn btn-sm ps-btn-outline">Open</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- Collapsed Archived Pets Panel with 1-Click Restore --}}
@if($archivedPets->isNotEmpty())
    <div class="ps-frame p-3 mb-4">
        <details>
            <summary class="small fw-semibold" style="cursor:pointer;color:var(--ps-pine);">
                Archived Pets ({{ $archivedPets->count() }}) — Click to view or restore
            </summary>
            <div class="d-grid gap-2 mt-3">
                @foreach($archivedPets as $archived)
                    <div class="p-2 px-3 rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.1);">
                        <div class="small">
                            <strong>{{ $archived->name }}</strong>
                            <span class="ps-tag ps-tag-sand ms-1">Archived</span>
                            <span class="ps-muted ms-2">{{ $archived->species }} · {{ $archived->breed }}</span>
                        </div>
                        <form method="POST" action="{{ route('owner.pets.restore', $archived->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm ps-btn-outline">Restore Pet</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </details>
    </div>
@endif

{{-- Saved Veterinarians Panel --}}
<div class="ps-frame p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="ps-serif fs-4 mb-0">Saved Veterinarians</h2>
            <div class="small ps-muted">Quick access to your trusted Clinics and practitioners</div>
        </div>
        <a href="{{ url('/#directory') }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">Browse Directory →</a>
    </div>

    @if($savedVets->isEmpty())
        <div class="p-3 rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            <div class="small ps-muted">
                You have not saved any Veterinarians yet. Save favorite practitioners from the directory or profile pages for quick Appointment scheduling.
            </div>
            <a href="{{ url('/#directory') }}" class="btn btn-sm ps-btn-pine px-3">Browse Veterinarian Directory →</a>
        </div>
    @else
        <div class="row g-3">
            @foreach($savedVets as $savedVet)
                @php
                    $isAvailable = $savedVet->isAcceptingBookings();
                    $bookUrl = \Illuminate\Support\Facades\Route::has('owner.book')
                        ? route('owner.book', $savedVet)
                        : route('owner.appointments.index');
                @endphp
                <div class="col-md-6 js-saved-vet-card">
                    <div class="p-3 rounded-3 h-100 d-flex flex-column justify-content-between gap-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                        <div class="d-flex align-items-start gap-3">
                            @if($savedVet->photoUrl())
                                <img src="{{ $savedVet->photoUrl() }}" alt="{{ $savedVet->user->name }}" class="ps-avatar">
                            @else
                                <div class="ps-monogram">{{ $savedVet->initials() }}</div>
                            @endif
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <strong class="text-truncate">{{ $savedVet->user->name }}</strong>
                                    @if($isAvailable)
                                        <span class="ps-tag ps-tag-pine">Available</span>
                                    @else
                                        <span class="ps-tag ps-tag-crimson">Unavailable</span>
                                    @endif
                                </div>
                                <div class="small ps-muted text-truncate">{{ $savedVet->degree }} · {{ $savedVet->specialty }}</div>
                                <div class="small ps-muted text-truncate">{{ $savedVet->clinic_name }} — {{ $savedVet->thana_area }}, {{ $savedVet->district }}</div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    @foreach($savedVet->speciesList() as $sp)
                                        <span class="ps-tag ps-tag-sand">{{ $sp }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top" style="border-color:rgba(20,49,41,0.1) !important;">
                            <x-favorite-toggle-button :vet="$savedVet" :saved="true" :remove-card="true" />
                            <div class="d-flex gap-2">
                                <a href="{{ route('vets.show', $savedVet) }}" class="btn btn-sm ps-btn-outline">Profile</a>
                                @if($isAvailable)
                                    <a href="{{ $bookUrl }}" class="btn btn-sm ps-btn-pine">Book</a>
                                @else
                                    <button type="button" class="btn btn-sm ps-btn-outline" disabled>Unavailable</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
