@extends('layouts.portal')

@section('title', 'Veterinarians & Listings — Admin Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">ADMIN MODERATION · ZERO KYC QUEUE</span>
        <h1 class="ps-serif fs-2 mb-0">Veterinarians &amp; Listing Plans</h1>
        <div class="small ps-muted">
            Toggle Active / Suspended public visibility instantaneously or issue +30 Days complimentary Listing Plan grants logged at ৳0.
        </div>
    </div>
</div>

{{-- Registered Veterinarians Table --}}
<div class="ps-frame p-4 mb-4">
    <h2 class="ps-serif fs-4 mb-3">All Veterinarians ({{ $vets->count() }})</h2>
    <div class="table-responsive">
        <table class="table table-sm align-middle small mb-0">
            <thead>
                <tr class="ps-muted">
                    <th>Veterinarian</th>
                    <th>Clinic &amp; Location</th>
                    <th>Listing Status</th>
                    <th>Expires</th>
                    <th class="text-end">Moderation &amp; +30d Grant</th>
                </tr>
            </thead>
            <tbody>
                @foreach($vets as $vet)
                    @php $status = $vet->listingStatus(); @endphp
                    <tr>
                        <td>
                            <a href="{{ route('vets.show', $vet) }}" class="fw-semibold text-decoration-none" style="color:var(--ps-pine);">
                                {{ $vet->user->name }}
                            </a>
                            <div class="ps-muted">{{ $vet->user->email }}</div>
                            <div class="mt-1">
                                @foreach($vet->speciesList() as $sp)
                                    <span class="ps-tag ps-tag-sand me-1">{{ $sp }}</span>
                                @endforeach
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $vet->clinic_name }}</div>
                            <div class="ps-muted">{{ $vet->clinic_address }}</div>
                            <div class="ps-muted">{{ $vet->thana_area }}, {{ $vet->district }}</div>
                        </td>
                        <td>
                            <span class="ps-tag {{ $status === 'Active' || $status === 'Trial' ? 'ps-tag-pine' : ($status === 'Suspended' ? 'ps-tag-crimson' : 'ps-tag-ochre') }}">
                                {{ $status }}
                            </span>
                            <div class="ps-muted mt-1">{{ $vet->isAcceptingBookings() ? 'Discoverable' : 'Hidden' }}</div>
                        </td>
                        <td>
                            <div>{{ $vet->listing_expires_at?->format('M d, Y') ?? '—' }}</div>
                            <div class="ps-muted">{{ $vet->daysRemaining() }}d left</div>
                        </td>
                        <td class="text-end">
                            <div class="d-flex flex-wrap justify-content-end gap-2">
                                <form method="POST" action="{{ route('admin.vets.toggle-suspend', $vet) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $vet->is_suspended ? 'ps-btn-pine' : 'btn-outline-danger' }}">
                                        {{ $vet->is_suspended ? 'Restore Active' : 'Suspend' }}
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('admin.vets.grant-listing', $vet) }}" class="d-inline-flex gap-1 align-items-center">
                                    @csrf
                                    <input type="text" name="note" class="form-control form-control-sm" style="max-width:140px;" maxlength="255" placeholder="Grant note (optional)">
                                    <button type="submit" class="btn btn-sm ps-btn-outline">+30 Days (Manual Grant)</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- Recent Listing Ledger --}}
<div class="ps-frame p-4">
    <h2 class="ps-serif fs-4 mb-3">Recent Listing Plan Ledger ({{ $recentPayments->count() }})</h2>
    @if($recentPayments->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No listing renewals or Admin grants recorded yet.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle small mb-0">
                <thead>
                    <tr class="ps-muted">
                        <th>Recorded At</th>
                        <th>Veterinarian</th>
                        <th>Entry Type</th>
                        <th>Coverage</th>
                        <th>Amount</th>
                        <th>Note / Issuer</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($recentPayments as $entry)
                        <tr>
                            <td>{{ $entry->created_at?->format('M d, Y h:i A') }}</td>
                            <td>
                                <strong>{{ $entry->vetProfile?->user?->name ?? '—' }}</strong>
                                <div class="ps-muted">{{ $entry->vetProfile?->clinic_name ?? '' }}</div>
                            </td>
                            <td>
                                <span class="ps-tag {{ $entry->entry_type === 'admin_grant' ? 'ps-tag-ochre' : 'ps-tag-pine' }}">
                                    {{ $entry->entry_type === 'admin_grant' ? 'Admin Grant' : 'Paid Renewal' }}
                                </span>
                            </td>
                            <td>
                                {{ $entry->period_starts_at?->format('M d, Y') }} → {{ $entry->period_ends_at?->format('M d, Y') }} (+{{ $entry->days_added }}d)
                            </td>
                            <td class="fw-bold">৳{{ number_format($entry->amount_bdt) }}</td>
                            <td class="ps-muted">
                                {{ $entry->note ?? '—' }}
                                @if($entry->grantedByAdmin)
                                    <div>By {{ $entry->grantedByAdmin->name }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
