@extends('layouts.portal')

@section('title', 'Promo Codes — Admin Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">ADMIN PROMO CODES · DEPOSIT-ONLY</span>
        <h1 class="ps-serif fs-2 mb-0">Promo Codes</h1>
        <div class="small ps-muted">Manage flat BDT or percentage Promo Codes applied strictly to the flat ৳{{ number_format($bookingDeposit) }} Booking Deposit (1 redemption per Pet Parent).</div>
    </div>
</div>

{{-- Create Promo Code Form --}}
<div class="ps-frame p-4 mb-4">
    <h2 class="ps-serif fs-4 mb-3">Create New Promo Code</h2>
    <form method="POST" action="{{ route('admin.promos.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Code (Auto-Uppercase)</label>
                <input type="text" name="code" value="{{ old('code') }}" class="form-control text-uppercase" placeholder="e.g. PAWS50" maxlength="40" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Discount Type</label>
                <select name="discount_type" class="form-select" required>
                    <option value="flat" @selected(old('discount_type', 'flat') === 'flat')>Flat BDT Off Deposit</option>
                    <option value="percent" @selected(old('discount_type') === 'percent')>Percentage Off Deposit</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Value (৳ or %)</label>
                <input type="number" name="discount_value" value="{{ old('discount_value', 50) }}" min="1" max="1000" class="form-control" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Max Discount (৳)</label>
                <input type="number" name="max_discount_bdt" value="{{ old('max_discount_bdt') }}" min="1" max="1000" class="form-control" placeholder="Optional">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Global Max Uses</label>
                <input type="number" name="max_uses" value="{{ old('max_uses') }}" min="1" max="100000" class="form-control" placeholder="Unlimited">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Expires On</label>
                <input type="date" name="expires_at" value="{{ old('expires_at') }}" class="form-control">
            </div>
            <div class="col-md-9 d-flex align-items-end justify-content-between gap-2">
                <div class="small ps-muted">
                    Discounts cap automatically at ৳{{ number_format($bookingDeposit) }} (৳0 — Promo Waived) and never reduce Veterinarian consultation fees.
                </div>
                <button type="submit" class="btn ps-btn-pine px-4 flex-shrink-0">Create Promo Code</button>
            </div>
        </div>
    </form>
</div>

{{-- Existing Promo Codes Table --}}
<div class="ps-frame p-4">
    <h2 class="ps-serif fs-4 mb-3">All Promo Codes ({{ $promos->count() }})</h2>
    @if($promos->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No Promo Codes created yet. Create a deposit coupon above for Pet Parents to apply during Appointment checkout.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle small mb-0">
                <thead>
                    <tr class="ps-muted">
                        <th>Code</th>
                        <th>Deposit Discount</th>
                        <th>Redemptions</th>
                        <th>Expires</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($promos as $promo)
                        @php
                            $used = (int) $promo->redemptions_count;
                            $statusLabel = $promo->statusLabel($used);
                        @endphp
                        <tr>
                            <td>
                                <strong style="color:var(--ps-pine);letter-spacing:0.03em;">{{ $promo->code }}</strong>
                            </td>
                            <td>
                                <span>{{ $promo->discountSummaryLabel() }}</span>
                            </td>
                            <td>
                                <strong>{{ $used }} / {{ $promo->max_uses !== null ? number_format($promo->max_uses) : '∞' }}</strong>
                            </td>
                            <td class="ps-muted">
                                {{ $promo->expires_at ? $promo->expires_at->format('M d, Y') : 'No expiry' }}
                            </td>
                            <td>
                                <span class="ps-tag {{ $promo->statusBadgeClass($used) }}">{{ $statusLabel }}</span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <form method="POST" action="{{ route('admin.promos.toggle', $promo) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm ps-btn-outline">
                                            {{ $promo->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>
                                    @if($used === 0)
                                        <form method="POST" action="{{ route('admin.promos.destroy', $promo) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    @else
                                        <span class="ps-muted" title="Redeemed Promo Codes stay in audit history; deactivate instead.">Redeemed · Deactivate instead</span>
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
