@extends('layouts.portal')

@section('title', 'Appointments — Pet Parent Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">STRICTLY BOOK-ONLY · MODEL C</span>
        <h1 class="ps-serif fs-2 mb-0">My Appointments</h1>
        <div class="small ps-muted">Track confirmed visits, Tele-Vet meeting links, and split Invoices.</div>
    </div>
    <a href="{{ url('/#directory') }}" class="btn btn-sm ps-btn-pine px-3">+ Find a Veterinarian</a>
</div>

<div class="ps-frame p-3 mb-4 small" style="background:var(--ps-canvas);">
    <strong>Book-Only Policy:</strong> Appointments cannot be self-cancelled or self-rescheduled by Pet Parents. For genuine disputes or clinic changes, submit a request via the <a href="{{ route('owner.tickets.index') }}" class="fw-semibold" style="color:var(--ps-pine);">Support Desk</a>.
</div>

@if($appointments->isEmpty())
    <div class="ps-frame p-4 text-center">
        <p class="ps-muted mb-3">You have not booked any Appointments yet.</p>
        <a href="{{ url('/#directory') }}" class="btn btn-sm ps-btn-pine px-4">Browse Veterinarians →</a>
    </div>
@else
    <div class="d-grid gap-3">
        @foreach($appointments as $appointment)
            @php
                $pet = $appointment->pet;
                $vetProfile = $appointment->vet?->vetProfile;
                $invoice = $appointment->invoice;
            @endphp
            <div class="ps-frame p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <strong class="fs-6">{{ $appointment->booking_code }}</strong>
                            <span class="ps-tag {{ $appointment->statusBadgeClass() }}">{{ $appointment->statusLabel() }}</span>
                            <span class="ps-tag {{ $appointment->triageBadgeClass() }}">{{ $appointment->triage_level }}</span>
                            <span class="ps-tag ps-tag-sand">{{ $appointment->consultModeLabel() }}</span>
                        </div>
                        <div class="fw-semibold">
                            {{ $pet?->name ?? 'Unknown Pet' }}
                            @if($pet?->trashed())
                                <span class="ps-tag ps-tag-sand ms-1">(Archived)</span>
                            @endif
                            <span class="ps-muted fw-normal">· {{ $appointment->visit_reason }}</span>
                        </div>
                        <div class="small ps-muted mt-1">
                            <i class="bi bi-calendar-event me-1"></i>{{ $appointment->appointment_date->format('D, d M Y') }} · {{ $appointment->time_window }}
                        </div>
                        <div class="small ps-muted mt-1">
                            <i class="bi bi-hospital me-1"></i>{{ $appointment->vet?->name }}
                            @if($vetProfile)
                                — {{ $vetProfile->clinic_name }} ({{ $vetProfile->thana_area }}, {{ $vetProfile->district }})
                            @endif
                        </div>
                        @if($appointment->online_meeting_link)
                            <div class="small mt-2">
                                <span class="ps-tag ps-tag-pine me-1">Tele-Vet Link</span>
                                <a href="{{ $appointment->online_meeting_link }}" target="_blank" rel="noopener" class="fw-semibold" style="color:var(--ps-pine);">
                                    {{ $appointment->online_meeting_link }}
                                </a>
                            </div>
                        @endif
                    </div>

                    <div class="text-md-end">
                        @if($invoice)
                            <div class="small">
                                <span class="ps-muted">Paid Online:</span>
                                <strong style="color:var(--ps-pine);">{{ $invoice->formattedOnlinePaidAmount() }}</strong>
                            </div>
                            <div class="small mb-2">
                                <span class="ps-muted">Due at Visit:</span>
                                <strong>{{ $invoice->due_at_visit_amount > 0 ? '৳'.number_format($invoice->due_at_visit_amount) : '৳0 (Pre-paid)' }}</strong>
                            </div>
                            <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-sm ps-btn-outline">
                                <i class="bi bi-receipt me-1"></i>View Invoice
                            </a>
                        @endif
                        @if($appointment->medicalRecord)
                            <div class="mt-2">
                                <a href="{{ route('prescriptions.show', $appointment->medicalRecord) }}" class="btn btn-sm ps-btn-pine">
                                    <i class="bi bi-file-medical me-1"></i>View Digital Rx
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
