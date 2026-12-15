@extends('layouts.portal')

@section('title', 'Overview & KPIs — Admin Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">ADMIN GOVERNANCE · 0% VET COMMISSION</span>
        <h1 class="ps-serif fs-2 mb-0">Overview &amp; Executive KPIs</h1>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.tickets.index') }}" class="btn btn-sm ps-btn-pine">
            Dispute Desk ({{ $openTicketCount }} open)
        </a>
        <a href="{{ route('admin.vets.index') }}" class="btn btn-sm ps-btn-outline">
            Manage Vets &amp; Listings
        </a>
    </div>
</div>

{{-- 4 Executive KPI Cards --}}
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Net Deposits Collected</div>
            <div class="ps-serif fs-2" style="color:var(--ps-pine);">৳{{ number_format($netDepositsCollected) }}</div>
            <div class="small ps-muted">
                {{ $paidInvoiceCount }} paid · {{ $refundedInvoiceCount }} refunded (excluded)
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Monthly Listing Revenue</div>
            <div class="ps-serif fs-2" style="color:var(--ps-pine);">৳{{ number_format($monthlyListingRevenue) }}</div>
            <div class="small ps-muted">
                {{ $paidRenewalCount }} paid renewals · {{ $adminGrantCount }} ৳0 grants
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Active Marketplace</div>
            <div class="ps-serif fs-4 mt-1">
                {{ $ownerCount }} Parents · {{ $activePetCount }} Pets · {{ $discoverableVetCount }}/{{ $totalVetCount }} Vets
            </div>
            <div class="small ps-muted mt-1">{{ $archivedPetCount }} archived · {{ $suspendedVetCount }} suspended · {{ $expiredVetCount }} expired</div>
            <div class="small fw-semibold mt-2">
                @forelse($speciesBreakdown as $sp => $count)
                    <span class="ps-tag ps-tag-sand me-1 mb-1">{{ $sp }}: {{ $count }}</span>
                @empty
                    <span class="ps-muted">No active pets yet</span>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Appointment Completion Rate</div>
            <div class="ps-serif fs-2">{{ number_format($completionRate, 1) }}%</div>
            <div class="small ps-muted">
                {{ $completedCount }} completed · {{ $cancelledCount }} cancelled · {{ $noShowCount }} no-show · {{ $activeAppointmentsCount }} active
            </div>
        </div>
    </div>
</div>

{{-- Operational Shortcuts --}}
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="ps-frame p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="small ps-muted">Open / In-Progress Tickets</div>
                <div class="ps-serif fs-4">{{ $openTicketCount }}</div>
            </div>
            <a href="{{ route('admin.tickets.index') }}" class="btn btn-sm ps-btn-outline">Open Desk →</a>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ps-frame p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="small ps-muted">Discoverable Veterinarians</div>
                <div class="ps-serif fs-4">{{ $discoverableVetCount }} / {{ $totalVetCount }}</div>
            </div>
            <a href="{{ route('admin.vets.index') }}" class="btn btn-sm ps-btn-outline">Moderate →</a>
        </div>
    </div>
    <div class="col-md-4">
        <div class="ps-frame p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="small ps-muted">Active Deposit Promo Codes</div>
                <div class="ps-serif fs-4">{{ $activePromoCount }}</div>
            </div>
            <a href="{{ route('admin.promos.index') }}" class="btn btn-sm ps-btn-outline">Promo Codes →</a>
        </div>
    </div>
</div>

<div class="ps-frame p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="ps-serif fs-4 mb-0">Registered Veterinarians ({{ $vets->count() }})</h2>
        <a href="{{ route('admin.vets.index') }}" class="btn btn-sm ps-btn-outline">Open Moderation &amp; Grants</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle small mb-0">
            <thead>
                <tr class="ps-muted">
                    <th>Veterinarian</th>
                    <th>Clinic &amp; District</th>
                    <th>Accepted Species</th>
                    <th>Listing Status</th>
                    <th class="text-end">Profile</th>
                </tr>
            </thead>
            <tbody>
                @foreach($vets as $vet)
                    <tr>
                        <td>
                            <strong>{{ $vet->user->name }}</strong>
                            <div class="ps-muted">{{ $vet->user->email }}</div>
                        </td>
                        <td>
                            {{ $vet->clinic_name }}
                            <div class="ps-muted">{{ $vet->thana_area }}, {{ $vet->district }}</div>
                        </td>
                        <td>
                            @foreach($vet->speciesList() as $sp)
                                <span class="ps-tag ps-tag-pine me-1">{{ $sp }}</span>
                            @endforeach
                        </td>
                        <td>
                            @php $status = $vet->listingStatus(); @endphp
                            <span class="ps-tag {{ $status === 'Active' || $status === 'Trial' ? 'ps-tag-pine' : ($status === 'Suspended' ? 'ps-tag-crimson' : 'ps-tag-ochre') }}">
                                {{ $status }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('vets.show', $vet) }}" class="btn btn-sm ps-btn-outline">View</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
