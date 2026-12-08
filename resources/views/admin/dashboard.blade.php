@extends('layouts.portal')

@section('title', 'Overview & KPIs — Admin Portal')

@section('portal_content')
<div class="mb-4">
    <span class="ps-tag ps-tag-pine mb-1">ADMIN GOVERNANCE</span>
    <h1 class="ps-serif fs-2 mb-0">Overview &amp; Marketplace Snapshot</h1>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Registered Pet Parents</div>
            <div class="ps-serif fs-2">{{ $ownerCount }}</div>
            <div class="small ps-muted">Verified real accounts</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Active Pet Passports</div>
            <div class="ps-serif fs-2">{{ $activePetCount }}</div>
            <div class="small ps-muted">{{ $archivedPetCount }} archived</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Discoverable Veterinarians</div>
            <div class="ps-serif fs-2">{{ $discoverableVetCount }} / {{ $totalVetCount }}</div>
            <div class="small fw-semibold" style="color:var(--ps-pine);">Active &amp; unexpired listings</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="ps-frame p-3 h-100">
            <div class="small ps-muted">Species Breakdown</div>
            <div class="small fw-semibold mt-1">
                @forelse($speciesBreakdown as $sp => $count)
                    <span class="ps-tag ps-tag-sand me-1 mb-1">{{ $sp }}: {{ $count }}</span>
                @empty
                    <span class="ps-muted">No pets yet</span>
                @endforelse
            </div>
        </div>
    </div>
</div>

<div class="ps-frame p-4">
    <h2 class="ps-serif fs-4 mb-3">Registered Veterinarians ({{ $vets->count() }})</h2>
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
