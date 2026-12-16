@extends('layouts.app')

@section('title', 'Petshashto — Nationwide Veterinary Care for Bangladesh Households')

@section('content')
<div class="container py-4">
    {{-- 50/50 Split-Screen Editorial Hero (Zero text overlay on photography) --}}
    <section class="ps-frame p-4 p-lg-5 mb-4">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <span class="ps-tag ps-tag-pine mb-3">NATIONWIDE VETERINARY PRACTICE</span>
                <h1 class="ps-serif display-5 mb-3" style="line-height:1.08;">
                    Calm, clinical veterinary care—<em>built for Bangladesh households.</em>
                </h1>
                <p class="mb-4 ps-muted">
                    Compare In-Clinic, Tele-Vet, and Home Visit fees upfront. Lock any slot with a flat ৳100 Booking Deposit while your pet's Pet Passport travels across clinics.
                </p>

                <form method="GET" action="{{ route('home') }}#directory" class="row g-2 p-3 rounded-3 mb-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="col-sm-5">
                        <select name="district" class="form-select form-select-sm" aria-label="District">
                            <option value="">All Districts</option>
                            @foreach(array_keys($districts) as $dist)
                                <option value="{{ $dist }}" @selected($filters['district'] === $dist)>{{ $dist }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <select name="species" class="form-select form-select-sm" aria-label="Accepted Species">
                            <option value="">All Species</option>
                            @foreach($speciesList as $sp)
                                <option value="{{ $sp }}" @selected($filters['species'] === $sp)>{{ $sp }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-3">
                        <button type="submit" class="btn btn-sm ps-btn-pine w-100">Find Vets</button>
                    </div>
                </form>

                <div class="d-flex flex-wrap gap-4 small ps-muted">
                    <span><strong style="color:var(--ps-pine);">{{ $activeVetCount }}</strong> Active Vets</span>
                    <span><strong style="color:var(--ps-pine);">৳100</strong> Slot Deposit</span>
                    <span><strong style="color:var(--ps-pine);">0%</strong> Vet Commission</span>
                </div>
            </div>
            <div class="col-lg-6">
                <img src="{{ asset('images/hero-petshashto.jpg') }}" alt="Petshashto Veterinary Care" class="w-100" style="height:380px;object-fit:cover;object-position:75% 20%;border-radius:12px;border:1px solid rgba(20,49,41,0.14);">
            </div>
        </div>
    </section>

    {{-- Searchable & Filterable Horizontal Veterinarian Directory --}}
    <section id="directory" class="mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <h2 class="ps-serif fs-2 mb-0">Available Veterinarians</h2>
                <div class="small ps-muted">{{ $vets->count() }} verified listing{{ $vets->count() === 1 ? '' : 's' }} accepting Appointments across Bangladesh</div>
            </div>
            @if($filters['district'] !== '' || $filters['thana_area'] !== '' || $filters['species'] !== '' || $filters['mode'] !== '' || $filters['service'] !== '' || $filters['q'] !== '' || $filters['sort'] !== 'rating')
                <a href="{{ route('home') }}#directory" class="btn btn-sm ps-btn-outline">Reset Filters</a>
            @endif
        </div>

        <form method="GET" action="{{ route('home') }}#directory" class="ps-frame p-3 mb-3">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Keyword</label>
                    <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Vet, Clinic, Specialty, Area...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">District</label>
                    <select name="district" id="dir-district" class="form-select form-select-sm">
                        <option value="">All Districts</option>
                        @foreach(array_keys($districts) as $dist)
                            <option value="{{ $dist }}" @selected($filters['district'] === $dist)>{{ $dist }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Thana / Area</label>
                    <select name="thana_area" id="dir-thana" class="form-select form-select-sm">
                        <option value="">All Areas</option>
                        @foreach($thanaOptions as $thana)
                            <option value="{{ $thana }}" @selected($filters['thana_area'] === $thana)>{{ $thana }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Accepted Species</label>
                    <select name="species" class="form-select form-select-sm">
                        <option value="">Any Species</option>
                        @foreach($speciesList as $sp)
                            <option value="{{ $sp }}" @selected($filters['species'] === $sp)>{{ $sp }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Clinic Service</label>
                    <select name="service" class="form-select form-select-sm">
                        <option value="">Any Service</option>
                        @foreach($servicesList as $svc)
                            <option value="{{ $svc }}" @selected($filters['service'] === $svc)>{{ $svc }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Care Mode</label>
                    <select name="mode" class="form-select form-select-sm">
                        <option value="">All Care Modes</option>
                        <option value="clinic" @selected($filters['mode'] === 'clinic')>In-Clinic</option>
                        <option value="online" @selected($filters['mode'] === 'online')>Online Tele-Vet</option>
                        <option value="home" @selected($filters['mode'] === 'home')>Home Visit</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Sort By</label>
                    <select name="sort" class="form-select form-select-sm">
                        <option value="rating" @selected($filters['sort'] === 'rating')>Highest Rated</option>
                        <option value="lowest_fee" @selected($filters['sort'] === 'lowest_fee')>Lowest Consultation Fee</option>
                        <option value="most_reviewed" @selected($filters['sort'] === 'most_reviewed')>Most Reviewed</option>
                        <option value="available_today" @selected($filters['sort'] === 'available_today')>Most Available Today</option>
                    </select>
                </div>
                <div class="col-md-6 d-flex align-items-end justify-content-md-end">
                    <button type="submit" class="btn btn-sm ps-btn-pine px-4">Apply Directory Filters</button>
                </div>
            </div>
        </form>

        <div class="d-grid gap-3">
            @forelse($vets as $vet)
                <div class="ps-frame p-3 p-lg-4">
                    <div class="row align-items-center g-3">
                        <div class="col-lg-5">
                            <div class="d-flex align-items-start gap-3">
                                @if($vet->photoUrl())
                                    <img src="{{ $vet->photoUrl() }}" alt="{{ $vet->user->name }}" class="ps-avatar">
                                @else
                                    <div class="ps-monogram">{{ $vet->initials() }}</div>
                                @endif
                                <div>
                                    @php $stat = $reviewStats[(int) $vet->user_id] ?? ['avg_rating' => 0, 'review_count' => 0]; @endphp
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <h3 class="ps-serif fs-4 mb-0">{{ $vet->user->name }}</h3>
                                        <span class="ps-tag ps-tag-pine">{{ $vet->listingStatus() }}</span>
                                        @if($stat['review_count'] > 0)
                                            <span class="ps-tag ps-tag-ochre">★ {{ number_format($stat['avg_rating'], 1) }} ({{ $stat['review_count'] }})</span>
                                        @else
                                            <span class="ps-tag ps-tag-sand">New</span>
                                        @endif
                                    </div>
                                    <div class="small fw-semibold mb-1">{{ $vet->degree }} · {{ $vet->specialty }}</div>
                                    <div class="small ps-muted">
                                        <i class="bi bi-geo-alt me-1"></i>{{ $vet->clinic_name }} — {{ $vet->thana_area }}, {{ $vet->district }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-4">
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                @foreach($vet->speciesList() as $sp)
                                    <span class="ps-tag ps-tag-pine">{{ $sp }}</span>
                                @endforeach
                                @foreach(array_slice($vet->servicesList(), 0, 3) as $svc)
                                    <span class="ps-tag ps-tag-sand">{{ $svc }}</span>
                                @endforeach
                            </div>
                            <div class="small ps-muted">
                                Clinic <strong>{{ $vet->offers_clinic ? '৳'.$vet->clinic_fee : '—' }}</strong>
                                · Online <strong>{{ $vet->offers_online ? '৳'.$vet->online_fee : '—' }}</strong>
                                · Home <strong>{{ $vet->offers_home_visit ? '৳'.$vet->home_visit_fee : '—' }}</strong>
                            </div>
                        </div>

                        <div class="col-lg-3 text-lg-end">
                            @php $remainingToday = $todaySlots[$vet->id] ?? $vet->dailyCapacity(); @endphp
                            <div class="small fw-semibold mb-2" style="color:var(--ps-pine);">
                                {{ $remainingToday }} slot{{ $remainingToday === 1 ? '' : 's' }} left today · {{ $vet->slots_per_window }}/window
                            </div>
                            <div class="d-flex justify-content-lg-end flex-wrap gap-2">
                                @auth
                                    @if(auth()->user()->role === 'owner')
                                        <x-favorite-toggle-button :vet="$vet" :saved="in_array($vet->id, $favoriteVetIds ?? [], true)" />
                                    @endif
                                @endauth
                                <a href="{{ route('vets.show', $vet) }}" class="btn btn-sm ps-btn-outline px-3">View Profile</a>
                                @auth
                                    @if(auth()->user()->role === 'owner')
                                        <a href="{{ route('owner.book', $vet) }}" class="btn btn-sm ps-btn-pine px-3">Schedule</a>
                                    @endif
                                @else
                                    <a href="{{ route('login', ['redirect' => '/owner/book/'.$vet->id]) }}" class="btn btn-sm ps-btn-pine px-3">Sign In</a>
                                @endauth
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="ps-frame p-4 text-center ps-muted">
                    No active Veterinarians match the selected filters right now. <a href="{{ route('home') }}#directory" style="color:var(--ps-pine);">Clear filters</a> to browse all clinics.
                </div>
            @endforelse
        </div>
    </section>

    {{-- Bottom Dual CTA Panel --}}
    <section id="for-vets" class="row g-3">
        <div class="col-lg-6">
            <div class="ps-frame p-4 h-100" style="background:var(--ps-pine);color:#ffffff;">
                <span class="ps-tag" style="background:rgba(255,255,255,0.14);color:#ffffff;">FOR VETERINARIANS &amp; CLINICS</span>
                <h3 class="ps-serif fs-3 text-white mt-2">Start with a 30-day free trial.</h3>
                <p class="small opacity-75 mb-3">
                    Zero KYC waiting gates and 0% commission on consultation fees. Flat ৳1,000/month Listing Plan after your 30-day trial, with direct slot capacity control.
                </p>
                <a href="{{ route('register', ['role' => 'vet']) }}" class="btn btn-sm bg-white fw-semibold px-3" style="color:var(--ps-pine);border-radius:8px;">
                    Create Veterinarian Account →
                </a>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="ps-frame p-4 h-100" style="background:var(--ps-sage-tint);">
                <span class="ps-tag ps-tag-pine">TRANSPARENT PRICING</span>
                <h3 class="ps-serif fs-3 mt-2">৳100 Booking Deposit Policy</h3>
                <p class="small mb-0">
                    Lock an Appointment window online with a flat ৳100 non-refundable Booking Deposit. In-Clinic and Home Visit consultation fees are paid directly at the Clinic or visit.
                </p>
            </div>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const districtsMap = @json($districts);
    const districtSelect = document.getElementById('dir-district');
    const thanaSelect = document.getElementById('dir-thana');
    if (!districtSelect || !thanaSelect) return;

    const currentThana = @json($filters['thana_area']);

    districtSelect.addEventListener('change', function () {
        const selected = districtSelect.value;
        const list = selected && districtsMap[selected]
            ? districtsMap[selected]
            : Object.values(districtsMap).flat();

        thanaSelect.innerHTML = '<option value="">All Areas</option>';
        list.forEach(function (area) {
            const opt = document.createElement('option');
            opt.value = area;
            opt.textContent = area;
            if (area === currentThana) opt.selected = true;
            thanaSelect.appendChild(opt);
        });
    });
});
</script>
@endpush
