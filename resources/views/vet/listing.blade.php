@extends('layouts.portal')

@section('title', 'Listing Plan — Veterinarian Portal')

@section('portal_content')
@php
    $planStatus = $vet->listingPlanStatus();
    $statusTagClass = match ($planStatus) {
        'Active', 'Trial' => 'ps-tag-pine',
        default => 'ps-tag-crimson',
    };
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">MODEL D · LISTING PLAN</span>
        <h1 class="ps-serif fs-2 mb-0">Monthly Listing Plan</h1>
        <div class="small ps-muted">{{ $vet->clinic_name }} · Flat ৳{{ number_format($monthlyFee) }} / {{ $cycleDays }} days · 0% consultation commission</div>
    </div>
    <a href="{{ route('vets.show', $vet) }}" class="btn btn-sm ps-btn-outline">View Public Profile</a>
</div>

@if($vet->is_suspended)
    <div class="ps-frame p-3 mb-4" style="background:var(--ps-crimson-tint);border-color:rgba(166,50,40,0.3);">
        <div class="small" style="color:var(--ps-crimson);">
            <strong>Moderation Notice:</strong> Your public directory visibility is currently suspended by Admin moderation. You can still manage confirmed Appointments and renew your Listing Plan cycle.
        </div>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted mb-1">Current Plan Status</div>
            <div class="d-flex align-items-center gap-2">
                <span class="ps-serif fs-2">{{ $planStatus }}</span>
                <span class="ps-tag {{ $statusTagClass }}">{{ $planStatus }}</span>
            </div>
            <div class="small mt-1 fw-semibold" style="color:{{ $planStatus === 'Expired' ? 'var(--ps-crimson)' : 'var(--ps-pine)' }};">
                {{ $planStatus === 'Expired' ? 'Plan expired — renew to reactivate' : $vet->daysRemaining().' days remaining' }}
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted mb-1">Directory Visibility</div>
            <div class="ps-serif fs-4">{{ $vet->isAcceptingBookings() ? 'Discoverable' : 'Hidden from Search' }}</div>
            <div class="small ps-muted mt-1">
                {{ $vet->isAcceptingBookings() ? 'Appears in public directory & accepts new Appointments.' : 'Hidden from public search; existing Appointments stay accessible.' }}
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted mb-1">Current Cycle Expires</div>
            <div class="ps-serif fs-4">{{ $vet->listing_expires_at ? $vet->listing_expires_at->format('M d, Y') : '—' }}</div>
            <div class="small ps-muted mt-1">{{ $vet->listing_expires_at ? $vet->listing_expires_at->format('h:i A') : '' }}</div>
        </div>
    </div>
</div>

{{-- Simulated +30 Days Renewal Checkout --}}
<div class="ps-frame p-4 mb-4">
    <div class="row g-4 align-items-center">
        <div class="col-lg-7">
            <span class="ps-tag ps-tag-sand mb-2">SIMULATED CHECKOUT · +{{ $cycleDays }} DAYS</span>
            <h2 class="ps-serif fs-4 mb-2">Renew Listing Plan (৳{{ number_format($monthlyFee) }})</h2>
            <p class="small ps-muted mb-2">
                @if($planStatus === 'Expired')
                    Your previous Listing Plan has expired. Renewing now activates immediately for <strong>{{ $cycleDays }} days</strong> starting today ({{ $nextStartsAt->format('M d, Y') }} → {{ $nextEndsAt->format('M d, Y') }}) and restores your Clinic to public directory search.
                @else
                    Renewing while {{ $planStatus }} <strong>stacks +{{ $cycleDays }} days</strong> directly onto your remaining balance ({{ $nextStartsAt->format('M d, Y') }} → {{ $nextEndsAt->format('M d, Y') }}), keeping every unused day intact.
                @endif
            </p>
            <div class="small fw-semibold" style="color:var(--ps-pine);">
                <i class="bi bi-shield-check me-1"></i>0% commission on In-Clinic, Online Tele-Vet, and Home Visit fees.
            </div>
        </div>

        <div class="col-lg-5">
            <form method="POST" action="{{ route('vet.listing.renew') }}" class="p-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                @csrf
                <div class="small fw-semibold mb-2">Select Payment Method</div>
                <div class="d-grid gap-2 mb-3">
                    @foreach($paymentMethods as $method)
                        <label class="d-flex align-items-center justify-content-between p-2 px-3 rounded-2 bg-white border" style="cursor:pointer;border-color:rgba(20,49,41,0.14) !important;">
                            <span class="small fw-semibold">
                                <input type="radio" name="payment_method" value="{{ $method }}" class="form-check-input me-2" @checked(old('payment_method', 'bKash') === $method)>
                                {{ $method }}
                            </span>
                            <span class="small ps-muted">৳{{ number_format($monthlyFee) }}</span>
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="btn ps-btn-pine w-100">
                    Pay ৳{{ number_format($monthlyFee) }} &amp; Extend +{{ $cycleDays }} Days
                </button>
            </form>
        </div>
    </div>
</div>

{{-- Payment & Grant Ledger --}}
<div class="ps-frame p-4">
    <h2 class="ps-serif fs-4 mb-3">Listing Payment Ledger ({{ $payments->count() }})</h2>
    @if($payments->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No listing payments recorded yet. Your 30-day Free Trial is tracked automatically from registration.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle small mb-0">
                <thead>
                    <tr class="ps-muted">
                        <th>Recorded At</th>
                        <th>Type</th>
                        <th>Method</th>
                        <th>Coverage Period</th>
                        <th>Days</th>
                        <th>Amount</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($payments as $payment)
                        <tr>
                            <td>{{ $payment->created_at?->format('M d, Y h:i A') }}</td>
                            <td>
                                @if($payment->entry_type === 'admin_grant')
                                    <span class="ps-tag ps-tag-ochre">Admin Grant</span>
                                @else
                                    <span class="ps-tag ps-tag-pine">Renewal</span>
                                @endif
                            </td>
                            <td class="fw-semibold">{{ $payment->payment_method }}</td>
                            <td>
                                {{ $payment->period_starts_at?->format('M d, Y') }} → {{ $payment->period_ends_at?->format('M d, Y') }}
                            </td>
                            <td>+{{ $payment->days_added }}d</td>
                            <td class="fw-bold">৳{{ number_format($payment->amount_bdt) }}</td>
                            <td class="ps-muted">{{ $payment->note ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
