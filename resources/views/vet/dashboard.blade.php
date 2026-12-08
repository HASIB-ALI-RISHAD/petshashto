@extends('layouts.portal')

@section('title', 'Patient Queue — Veterinarian Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">VETERINARIAN WORKSPACE</span>
        <h1 class="ps-serif fs-2 mb-0">{{ $user->name }}</h1>
        <div class="small ps-muted">{{ $vet->clinic_name }} · {{ $vet->thana_area }}, {{ $vet->district }}</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('vets.show', $vet) }}" class="btn btn-sm ps-btn-outline">Public Profile</a>
        <a href="{{ route('vet.settings') }}" class="btn btn-sm ps-btn-pine">Edit Clinic &amp; Schedule</a>
    </div>
</div>

{{-- 4 Practice KPI Cards --}}
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Daily Slot Capacity</div>
            <div class="ps-serif fs-2">0 / {{ $vet->dailyCapacity() }}</div>
            <div class="small ps-muted">{{ $vet->slots_per_window }} slots/window</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Completed Consultations</div>
            <div class="ps-serif fs-2">0</div>
            <div class="small ps-muted">Phase 1 Consultation Room</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Gross Consultation Fees</div>
            <div class="ps-serif fs-2">৳0</div>
            <div class="small fw-semibold" style="color:var(--ps-pine);">0% Platform Commission</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Monthly Listing Status</div>
            <div class="ps-serif fs-2">{{ $vet->listingStatus() }}</div>
            <div class="small fw-semibold" style="color:var(--ps-pine);">
                {{ $vet->isAcceptingBookings() ? $vet->daysRemaining().' days remaining' : 'Hidden from directory' }}
            </div>
        </div>
    </div>
</div>

{{-- Practice Configuration Snapshot --}}
<div class="ps-frame p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="ps-serif fs-4 mb-0">Active Practice Summary</h2>
        <a href="{{ route('vet.settings') }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">Update Settings →</a>
    </div>
    <div class="row g-3 small">
        <div class="col-md-6">
            <div class="fw-semibold mb-1">Accepted Species</div>
            <div class="d-flex flex-wrap gap-1 mb-3">
                @foreach($vet->speciesList() as $sp)
                    <span class="ps-tag ps-tag-pine">{{ $sp }}</span>
                @endforeach
            </div>
            <div class="fw-semibold mb-1">Clinic Services</div>
            <div class="d-flex flex-wrap gap-1">
                @forelse($vet->servicesList() as $svc)
                    <span class="ps-tag ps-tag-sand">{{ $svc }}</span>
                @empty
                    <span class="ps-muted">None selected yet — add services in Clinic &amp; Schedule.</span>
                @endforelse
            </div>
        </div>
        <div class="col-md-6">
            <div class="fw-semibold mb-1">Working Days &amp; Time Windows</div>
            <div class="ps-muted mb-2">{{ implode(', ', $vet->workingDaysList()) }}</div>
            <ul class="mb-0 ps-3 ps-muted">
                @foreach($vet->timeWindowsList() as $win)
                    <li>{{ $win }}</li>
                @endforeach
            </ul>
        </div>
    </div>
</div>

<div class="ps-frame p-4" style="background:var(--ps-canvas);">
    <h2 class="ps-serif fs-4 mb-1">Urgency-Prioritized Patient Queue</h2>
    <p class="small ps-muted mb-0">
        Your live `CRITICAL` → `URGENT` → `ROUTINE` patient queue, manual Digital Rx editor, and Consultation Room controls unlock in Phase 1 (Tickets 06 &amp; 08).
    </p>
</div>
@endsection
