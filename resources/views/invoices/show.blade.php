@extends('layouts.app')

@section('title', $invoice->invoice_no.' — Petshashto Invoice')

@section('content')
<div class="container py-4" style="max-width:860px;">
    @php
        $backRoute = match (auth()->user()->role) {
            'admin' => route('admin.dashboard'),
            'vet' => route('vet.dashboard'),
            default => route('owner.appointments.index'),
        };
        $pet = $appointment->pet;
        $isRefunded = $invoice->payment_status === 'refunded';
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <a href="{{ $backRoute }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">
            ← Back to Appointments
        </a>
        <button type="button" onclick="window.print()" class="btn btn-sm ps-btn-pine px-3">
            <i class="bi bi-printer me-1"></i>Print Invoice
        </button>
    </div>

    <div class="ps-frame p-4 p-lg-5">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 pb-4 mb-4 border-bottom" style="border-color:rgba(20,49,41,0.12) !important;">
            <div>
                <div class="ps-serif fs-3 fw-semibold" style="color:var(--ps-pine);">petshashto</div>
                <div class="small ps-muted">Appointment Booking Deposit &amp; Consultation Fee Receipt</div>
            </div>
            <div class="text-md-end">
                <div class="fw-bold fs-5">{{ $invoice->invoice_no }}</div>
                <div class="small ps-muted">Booking Code: <strong>{{ $appointment->booking_code }}</strong></div>
                <span class="ps-tag {{ $isRefunded ? 'ps-tag-crimson' : 'ps-tag-pine' }} mt-1">
                    {{ $isRefunded ? 'Refunded' : 'Paid' }}
                </span>
            </div>
        </div>

        <div class="row g-4 mb-4 small">
            <div class="col-md-6">
                <div class="text-uppercase fw-bold ps-muted mb-1" style="font-size:0.7rem;letter-spacing:0.06em;">Pet Parent &amp; Pet Passport</div>
                <div class="fw-semibold">{{ $appointment->owner->name }}</div>
                <div class="ps-muted">{{ $appointment->owner->email }}</div>
                <div class="mt-2">
                    <strong>{{ $pet->name }}</strong>
                    @if($pet->trashed())
                        <span class="ps-tag ps-tag-sand ms-1">(Archived)</span>
                    @endif
                    <span class="ps-muted">· {{ $pet->species }} ({{ $pet->breed }})</span>
                </div>
            </div>

            <div class="col-md-6">
                <div class="text-uppercase fw-bold ps-muted mb-1" style="font-size:0.7rem;letter-spacing:0.06em;">Veterinarian &amp; Clinic</div>
                <div class="fw-semibold">{{ $appointment->vet->name }}</div>
                @if($vetProfile)
                    <div>{{ $vetProfile->clinic_name }}</div>
                    <div class="ps-muted">{{ $vetProfile->clinic_address }}</div>
                    <div class="ps-muted">{{ $vetProfile->thana_area }}, {{ $vetProfile->district }}</div>
                @endif
            </div>
        </div>

        <div class="p-3 rounded-3 mb-4 small" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            <div class="row g-2">
                <div class="col-sm-4">
                    <div class="ps-muted">Appointment Date</div>
                    <strong>{{ $appointment->appointment_date->format('D, d M Y') }}</strong>
                </div>
                <div class="col-sm-4">
                    <div class="ps-muted">Time Window</div>
                    <strong>{{ $appointment->time_window }}</strong>
                </div>
                <div class="col-sm-4">
                    <div class="ps-muted">Care Mode</div>
                    <strong>{{ $appointment->consultModeLabel() }}</strong>
                </div>
            </div>
            @if($appointment->online_meeting_link)
                <div class="mt-3 pt-2 border-top" style="border-color:rgba(20,49,41,0.1) !important;">
                    <span class="ps-muted">Tele-Vet Meeting Link:</span>
                    <a href="{{ $appointment->online_meeting_link }}" target="_blank" rel="noopener" class="fw-semibold ms-1" style="color:var(--ps-pine);">
                        {{ $appointment->online_meeting_link }}
                    </a>
                </div>
            @endif
        </div>

        {{-- Split Breakdown: Paid Online vs. Due at Visit --}}
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="p-3 rounded-3 h-100" style="background:var(--ps-sage-tint);border:1px solid rgba(20,49,41,0.16);">
                    <div class="small text-uppercase fw-bold mb-2" style="color:var(--ps-pine);letter-spacing:0.05em;">Paid Online</div>
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Booking Deposit (Non-Refundable)</span>
                        <span>৳{{ number_format($invoice->booking_deposit) }}</span>
                    </div>
                    @if($invoice->promo_discount > 0)
                        <div class="d-flex justify-content-between small mb-1" style="color:var(--ps-pine);">
                            <span>Promo Code ({{ $invoice->promo_code_snapshot }})</span>
                            <span>−৳{{ number_format($invoice->promo_discount) }}</span>
                        </div>
                    @endif
                    @if($appointment->consult_mode === 'online')
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Pre-Paid Tele-Vet Consultation Fee</span>
                            <span>৳{{ number_format($invoice->vet_fee) }}</span>
                        </div>
                    @endif
                    <hr class="my-2" style="border-color:rgba(20,49,41,0.18);">
                    <div class="d-flex justify-content-between fw-bold" style="color:var(--ps-pine);">
                        <span>Total Paid Online ({{ $invoice->payment_method }})</span>
                        <span>৳{{ number_format($invoice->online_paid_amount) }}</span>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="p-3 rounded-3 h-100" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                    <div class="small text-uppercase fw-bold ps-muted mb-2" style="letter-spacing:0.05em;">Due at Visit</div>
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Veterinarian Consultation Fee (0% Commission)</span>
                        <span>৳{{ number_format($invoice->vet_fee) }}</span>
                    </div>
                    <div class="small ps-muted mb-2">
                        @if($appointment->consult_mode === 'online')
                            Pre-paid online in full with your Booking Deposit.
                        @else
                            Paid directly to the Veterinarian / Clinic at the visit.
                        @endif
                    </div>
                    <hr class="my-2" style="border-color:rgba(20,49,41,0.14);">
                    <div class="d-flex justify-content-between fw-bold">
                        <span>Remaining Due at Visit</span>
                        <span>{{ $invoice->due_at_visit_amount > 0 ? '৳'.number_format($invoice->due_at_visit_amount) : '৳0 (Pre-paid)' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="small ps-muted">
            @if($isRefunded && $invoice->refunded_at)
                Refunded on {{ $invoice->refunded_at->format('d M Y h:i A') }}.
            @else
                Issued {{ $invoice->created_at?->format('d M Y h:i A') }}. Strictly book-only policy: Pet Parents cannot self-cancel or self-reschedule; disputes are handled via Support Desk.
            @endif
        </div>
    </div>
</div>
@endsection
