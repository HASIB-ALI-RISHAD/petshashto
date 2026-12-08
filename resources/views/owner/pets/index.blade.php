@extends('layouts.portal')

@section('title', 'Pet Passports — Petshashto')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">LONGITUDINAL HEALTH RECORDS</span>
        <h1 class="ps-serif fs-2 mb-0">Pet Passports</h1>
    </div>
</div>

<div class="row g-4">
    {{-- Add Pet Passport Form --}}
    <div class="col-lg-5">
        <div class="ps-frame p-4">
            <h2 class="ps-serif fs-4 mb-3">Add New Pet Passport</h2>
            <form method="POST" action="{{ route('owner.pets.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Pet Name</label>
                    <input type="text" name="name" value="{{ old('name') }}" required class="form-control" placeholder="e.g., Milo">
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Species</label>
                        <select name="species" class="form-select" required>
                            @foreach($speciesList as $sp)
                                <option value="{{ $sp }}" @selected(old('species') === $sp)>{{ $sp }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Gender</label>
                        <select name="gender" class="form-select" required>
                            @foreach($genders as $g)
                                <option value="{{ $g }}" @selected(old('gender', 'Male') === $g)>{{ $g }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Breed</label>
                    <input type="text" name="breed" value="{{ old('breed') }}" required class="form-control" placeholder="e.g., Persian Longhair / Deshi">
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Date of Birth (Optional)</label>
                        <input type="date" name="dob" value="{{ old('dob') }}" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Age (Months)</label>
                        <input type="number" name="age_months" value="{{ old('age_months', 12) }}" min="0" max="360" required class="form-control">
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Weight (kg)</label>
                        <input type="number" name="weight_kg" value="{{ old('weight_kg', '3.50') }}" step="0.01" min="0.05" max="150" required class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Microchip No. (Optional)</label>
                        <input type="text" name="microchip_no" value="{{ old('microchip_no') }}" class="form-control" placeholder="Blank unless entered">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Known Allergies (Optional)</label>
                    <input type="text" name="allergies" value="{{ old('allergies') }}" class="form-control" placeholder="e.g., Penicillin, Sulfonamides">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Pet Photo (JPG / PNG / WebP, max 2 MB)</label>
                    <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" class="form-control form-control-sm">
                </div>

                <div class="form-check mb-4">
                    <input type="checkbox" name="neutered" value="1" id="add-neutered" class="form-check-input" @checked(old('neutered'))>
                    <label class="form-check-label small" for="add-neutered">Spayed / Neutered</label>
                </div>

                <button type="submit" class="btn ps-btn-pine w-100">Create Pet Passport</button>
            </form>
        </div>
    </div>

    {{-- Active & Archived Pet Passports --}}
    <div class="col-lg-7">
        <div class="ps-frame p-4 mb-4">
            <h2 class="ps-serif fs-4 mb-3">Active Pets ({{ $pets->count() }})</h2>
            @forelse($pets as $pet)
                <div class="p-3 rounded-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="d-flex align-items-center gap-3">
                        @if($pet->photoUrl())
                            <img src="{{ $pet->photoUrl() }}" alt="{{ $pet->name }}" class="ps-avatar">
                        @else
                            <div class="ps-monogram">{{ $pet->monogram() }}</div>
                        @endif
                        <div>
                            <div class="d-flex align-items-center gap-2">
                                <strong>{{ $pet->name }}</strong>
                                <span class="ps-tag ps-tag-pine">{{ $pet->species }}</span>
                            </div>
                            <div class="small ps-muted">{{ $pet->breed }} · {{ $pet->gender }} · {{ $pet->age_months }} mos · {{ $pet->weight_kg }} kg</div>
                            @if($pet->microchip_no)
                                <div class="small ps-muted">Microchip: {{ $pet->microchip_no }}</div>
                            @endif
                            @if($pet->allergies)
                                <div class="small fw-semibold" style="color:var(--ps-crimson);">Allergies: {{ $pet->allergies }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('owner.pets.show', $pet) }}" class="btn btn-sm ps-btn-pine">View / Edit</a>
                    </div>
                </div>
            @empty
                <p class="small ps-muted mb-0">No active Pet Passports yet. Use the form on the left to add your first pet.</p>
            @endforelse
        </div>

        @if($archivedPets->isNotEmpty())
            <div class="ps-frame p-4">
                <details open>
                    <summary class="fw-semibold small" style="cursor:pointer;color:var(--ps-pine);">
                        Archived Pets ({{ $archivedPets->count() }})
                    </summary>
                    <div class="d-grid gap-2 mt-3">
                        @foreach($archivedPets as $archived)
                            <div class="p-3 rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                                <div>
                                    <strong>{{ $archived->name }}</strong>
                                    <span class="ps-tag ps-tag-sand ms-1">Archived</span>
                                    <div class="small ps-muted">{{ $archived->species }} · {{ $archived->breed }} · Archived {{ $archived->deleted_at?->diffForHumans() }}</div>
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
    </div>
</div>
@endsection
