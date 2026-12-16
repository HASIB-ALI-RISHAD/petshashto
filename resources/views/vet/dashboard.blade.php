@extends('layouts.portal')

@section('title', 'Patient Queue — Veterinarian Portal')

@section('portal_content')
@php
    $listingStatus = $vet->listingStatus();
    $planStatus = $vet->listingPlanStatus();
@endphp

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

@if(! $vet->isAcceptingBookings())
    <div class="ps-frame p-3 mb-4" style="background:var(--ps-ochre-tint);border-color:rgba(201,123,36,0.35);">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
            <div>
                <strong>Listing {{ $listingStatus }}:</strong> You are hidden from public directory search and new Appointments, while pre-existing confirmed Appointments below remain fully accessible for Consultations and Digital Rx.
            </div>
            @if($planStatus === 'Expired')
                <a href="{{ route('vet.listing') }}" class="btn btn-sm ps-btn-pine">Renew Listing Plan →</a>
            @endif
        </div>
    </div>
@endif

{{-- 4 Practice KPI Cards --}}
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Today's Slots</div>
            <div class="ps-serif fs-2">{{ $todayBookedSlots }} / {{ $vet->dailyCapacity() }}</div>
            <div class="small ps-muted">{{ $vet->slots_per_window }} slots/window</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Completed Consultations</div>
            <div class="ps-serif fs-2">{{ $completedConsultationsCount }}</div>
            <div class="small ps-muted">Signed Digital Prescriptions</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Gross Consultation Fees</div>
            <div class="ps-serif fs-2">৳{{ number_format($grossConsultationFees) }}</div>
            <div class="small fw-semibold" style="color:var(--ps-pine);">0% Platform Commission</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Monthly Listing Status</div>
            <div class="ps-serif fs-2">{{ $listingStatus }}</div>
            <div class="small fw-semibold" style="color:{{ $vet->isAcceptingBookings() ? 'var(--ps-pine)' : 'var(--ps-crimson)' }};">
                {{ $vet->isAcceptingBookings() ? $vet->daysRemaining().' days remaining' : 'Hidden from directory' }}
            </div>
        </div>
    </div>
</div>

{{-- Urgency-Prioritized Patient Queue --}}
<div class="ps-frame p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="ps-serif fs-4 mb-0">Active Patient Queue ({{ $activeQueue->count() }})</h2>
            <div class="small ps-muted">Prioritized automatically by Triage Level: <strong>CRITICAL → URGENT → ROUTINE</strong>, then date.</div>
        </div>
    </div>

    @if($activeQueue->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No active confirmed or in-progress Appointments in your queue right now.
        </div>
    @else
        <div class="d-grid gap-3">
            @foreach($activeQueue as $appt)
                @php
                    $pet = $appt->pet;
                @endphp
                <div class="p-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <strong class="fs-6">{{ $appt->booking_code }}</strong>
                                <span class="ps-tag {{ $appt->triageBadgeClass() }}">{{ $appt->triage_level }}</span>
                                <span class="ps-tag {{ $appt->statusBadgeClass() }}">{{ $appt->statusLabel() }}</span>
                                <span class="ps-tag ps-tag-sand">{{ $appt->consultModeLabel() }}</span>
                            </div>
                            <div class="fw-semibold">
                                {{ $pet?->name ?? 'Unknown Pet' }}
                                @if($pet?->trashed())
                                    <span class="ps-tag ps-tag-sand ms-1">(Archived)</span>
                                @endif
                                <span class="ps-muted fw-normal">· {{ $pet?->species }} ({{ $pet?->breed }}) · Pet Parent: {{ $appt->owner?->name }}</span>
                            </div>
                            <div class="small ps-muted mt-1">
                                <i class="bi bi-calendar-event me-1"></i>{{ $appt->appointment_date->format('D, d M Y') }} · {{ $appt->time_window }} · Reason: {{ $appt->visit_reason }}
                            </div>
                            <div class="small mt-1">
                                <strong>Symptoms:</strong> {{ $appt->symptoms }}
                            </div>
                            @if($pet?->allergies)
                                <div class="small mt-1 fw-semibold" style="color:var(--ps-crimson);">
                                    <i class="bi bi-exclamation-octagon me-1"></i>Allergies: {{ $pet->allergies }}
                                </div>
                            @endif
                            @if($appt->online_meeting_link)
                                <div class="small mt-1">
                                    <span class="ps-tag ps-tag-pine me-1">Tele-Vet Link</span>
                                    <a href="{{ $appt->online_meeting_link }}" target="_blank" rel="noopener" style="color:var(--ps-pine);">{{ $appt->online_meeting_link }}</a>
                                </div>
                            @endif
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            @if($appt->status === 'confirmed')
                                <form method="POST" action="{{ route('vet.appointments.start', $appt) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm ps-btn-pine px-3">Start Consultation →</button>
                                </form>
                            @else
                                <a href="{{ route('vet.appointments.show', $appt) }}" class="btn btn-sm ps-btn-pine px-3">Open Consultation Room →</a>
                            @endif

                            <button type="button" class="btn btn-sm ps-btn-outline" data-bs-toggle="collapse" data-bs-target="#reschedule-{{ $appt->id }}">Reschedule</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#cancel-{{ $appt->id }}">Cancel &amp; Refund</button>

                            @if($appt->canMarkNoShow())
                                <form method="POST" action="{{ route('vet.appointments.no-show', $appt) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm ps-btn-outline">Mark No-Show</button>
                                </form>
                            @endif
                            @if($appt->invoice)
                                <a href="{{ route('invoices.show', $appt->invoice) }}" class="btn btn-sm ps-btn-outline">Invoice</a>
                            @endif
                        </div>
                    </div>

                    <div id="reschedule-{{ $appt->id }}" class="collapse mt-3 pt-3 border-top" style="border-color:rgba(20,49,41,0.12) !important;">
                        <form method="POST" action="{{ route('vet.appointments.reschedule', $appt) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">New Date</label>
                                <input type="date" name="appointment_date" value="{{ $appt->appointment_date->toDateString() }}" min="{{ now()->toDateString() }}" max="{{ now()->addDays(30)->toDateString() }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-semibold mb-1">New Time Window</label>
                                <select name="time_window" class="form-select form-select-sm" required>
                                    @foreach($vet->timeWindowsList() as $win)
                                        <option value="{{ $win }}" @selected($appt->time_window === $win)>{{ $win }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-sm ps-btn-pine w-100">Confirm Reschedule</button>
                            </div>
                        </form>
                    </div>

                    <div id="cancel-{{ $appt->id }}" class="collapse mt-3 pt-3 border-top" style="border-color:rgba(20,49,41,0.12) !important;">
                        <form method="POST" action="{{ route('vet.appointments.cancel', $appt) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-9">
                                <label class="form-label small fw-semibold mb-1">Cancellation Reason (Refunds online payment &amp; releases Promo Code)</label>
                                <input type="text" name="cancellation_reason" class="form-control form-control-sm" placeholder="e.g. Clinic emergency / Veterinarian unavailable" maxlength="255" required>
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-sm btn-danger w-100">Confirm Cancel &amp; Refund</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- Historical Consultations & Resolved Appointments --}}
<div class="ps-frame p-4">
    <h2 class="ps-serif fs-4 mb-3">Recent Completed &amp; Resolved Appointments ({{ $pastAppointments->count() }})</h2>
    @if($pastAppointments->isEmpty())
        <div class="small ps-muted">No completed, cancelled, or no-show Appointments yet.</div>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle small mb-0">
                <thead>
                    <tr class="ps-muted">
                        <th>Appointment</th>
                        <th>Pet &amp; Pet Parent</th>
                        <th>Date &amp; Mode</th>
                        <th>Status</th>
                        <th>Clinic Fee</th>
                        <th class="text-end">Records</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pastAppointments as $appt)
                        <tr>
                            <td><strong>{{ $appt->booking_code }}</strong></td>
                            <td>
                                {{ $appt->pet?->name ?? 'Unknown Pet' }}
                                @if($appt->pet?->trashed())
                                    <span class="ps-tag ps-tag-sand ms-1">(Archived)</span>
                                @endif
                                <div class="ps-muted">{{ $appt->owner?->name }}</div>
                            </td>
                            <td>
                                {{ $appt->appointment_date->format('M d, Y') }}
                                <div class="ps-muted">{{ $appt->consultModeLabel() }}</div>
                            </td>
                            <td>
                                <span class="ps-tag {{ $appt->statusBadgeClass() }}">{{ $appt->statusLabel() }}</span>
                            </td>
                            <td class="fw-semibold">
                                @if($appt->invoice)
                                    ৳{{ number_format($appt->invoice->vet_fee) }}
                                    @if($appt->invoice->payment_status === 'refunded')
                                        <span class="ps-muted">(Refunded)</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ route('vet.appointments.show', $appt) }}" class="btn btn-sm ps-btn-outline">Room</a>
                                    @if($appt->invoice)
                                        <a href="{{ route('invoices.show', $appt->invoice) }}" class="btn btn-sm ps-btn-outline">Invoice</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
