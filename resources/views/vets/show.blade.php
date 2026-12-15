@extends('layouts.app')

@section('title', $vet->user->name.' — Petshashto Veterinarian Profile')

@section('content')
<div class="container py-4">
    <div class="mb-3">
        <a href="{{ route('home') }}#directory" class="small text-decoration-none fw-semibold" style="color:var(--ps-pine);">
            ← Back to Veterinarian Directory
        </a>
    </div>

    @if(! $vet->isAcceptingBookings())
        <div class="ps-frame p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:var(--ps-crimson-tint);border-color:rgba(166,50,40,0.3);">
            <div class="small" style="color:var(--ps-crimson);">
                <strong>Currently Not Accepting New Bookings:</strong> This Veterinarian's Listing Plan is currently {{ strtolower($vet->listingStatus()) }}.
            </div>
            <a href="{{ route('home') }}#directory" class="btn btn-sm ps-btn-outline">Browse Available Veterinarians</a>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            {{-- Header Card --}}
            <div class="ps-frame p-4 mb-4">
                <div class="d-flex flex-wrap align-items-start gap-3 mb-3">
                    @if($vet->photoUrl())
                        <img src="{{ $vet->photoUrl() }}" alt="{{ $vet->user->name }}" style="width:88px;height:88px;object-fit:cover;border-radius:12px;border:1px solid rgba(20,49,41,0.14);">
                    @else
                        <div class="ps-monogram" style="width:88px;height:88px;font-size:2rem;">{{ $vet->initials() }}</div>
                    @endif
                    <div class="flex-grow-1">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <h1 class="ps-serif fs-2 mb-0">{{ $vet->user->name }}</h1>
                                <span class="ps-tag {{ $vet->isAcceptingBookings() ? 'ps-tag-pine' : 'ps-tag-crimson' }}">
                                    {{ $vet->listingStatus() }}
                                </span>
                            </div>
                            @auth
                                @if(auth()->user()->role === 'owner')
                                    <x-favorite-toggle-button :vet="$vet" :saved="$isSaved ?? false" />
                                @endif
                            @endauth
                        </div>
                        <div class="fw-semibold mb-1">{{ $vet->degree }} · {{ $vet->specialty }}</div>
                        <div class="d-flex flex-wrap align-items-center gap-2 small ps-muted">
                            <span>Trusted Practitioner · {{ $vet->district }}</span>
                            @if($reviewCount > 0 && $averageRating !== null)
                                <span class="ps-tag ps-tag-ochre">★ {{ number_format($averageRating, 1) }} ({{ $reviewCount }} {{ $reviewCount === 1 ? 'review' : 'reviews' }})</span>
                            @else
                                <span class="ps-tag ps-tag-sand">No reviews yet</span>
                            @endif
                        </div>
                    </div>
                </div>

                @if($vet->bio)
                    <p class="mb-3">{{ $vet->bio }}</p>
                @endif

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="small fw-semibold mb-2">Accepted Species</div>
                        <div class="d-flex flex-wrap gap-1">
                            @foreach($vet->speciesList() as $sp)
                                <span class="ps-tag ps-tag-pine">{{ $sp }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="small fw-semibold mb-2">Clinic Services</div>
                        <div class="d-flex flex-wrap gap-1">
                            @forelse($vet->servicesList() as $svc)
                                <span class="ps-tag ps-tag-sand">{{ $svc }}</span>
                            @empty
                                <span class="small ps-muted">General clinical consultations</span>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            {{-- Text-Only Clinic Address Card (No maps/coordinates) --}}
            <div class="ps-frame p-4 mb-4">
                <h2 class="ps-serif fs-4 mb-2">Clinic Address &amp; Schedule</h2>
                <div class="p-3 rounded-3 mb-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="fw-semibold"><i class="bi bi-hospital me-2"></i>{{ $vet->clinic_name }}</div>
                    <div class="small ps-muted mt-1">{{ $vet->clinic_address }}</div>
                    <div class="small fw-semibold mt-1" style="color:var(--ps-pine);">{{ $vet->thana_area }}, {{ $vet->district }}</div>
                </div>

                <div class="row g-3 small">
                    <div class="col-md-6">
                        <div class="fw-semibold mb-1">Working Days</div>
                        <div class="d-flex flex-wrap gap-1">
                            @foreach($vet->workingDaysList() as $day)
                                <span class="ps-tag ps-tag-sand">{{ $day }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="fw-semibold mb-1">Time Windows ({{ $vet->slots_per_window }} slots/window · {{ $todayAvailability['total_remaining'] ?? 0 }} left today)</div>
                        <ul class="mb-0 ps-3 ps-muted">
                            @foreach($todayAvailability['windows'] ?? [] as $win)
                                <li>
                                    {{ $win['window'] }}
                                    — <strong style="color:{{ $win['is_full'] ? 'var(--ps-crimson)' : 'var(--ps-pine)' }};">{{ $win['is_full'] ? ($todayAvailability['open_weekday'] ? 'FULL today' : 'Closed today') : $win['remaining'].' of '.$win['capacity'].' left today' }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>

            {{-- Verified Reviews Section --}}
            <div class="ps-frame p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="ps-serif fs-4 mb-0">Verified Post-Visit Reviews ({{ $reviewCount }})</h2>
                        <div class="small ps-muted">Submitted exclusively by Pet Parents after completed Consultations.</div>
                    </div>
                    @if($reviewCount > 0 && $averageRating !== null)
                        <span class="ps-tag ps-tag-ochre">★ {{ number_format($averageRating, 1) }} Average</span>
                    @endif
                </div>

                @if($reviews->isEmpty())
                    <p class="small ps-muted mb-0">
                        No Verified Reviews yet for {{ $vet->user->name }}.
                    </p>
                @else
                    <div class="d-grid gap-3">
                        @foreach($reviews as $rev)
                            <div class="p-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                    <div>
                                        <strong>{{ $rev->owner?->name ?? 'Pet Parent' }}</strong>
                                        @if($rev->pet)
                                            <span class="small ps-muted">· {{ $rev->pet->species }} ({{ $rev->pet->name }})</span>
                                        @endif
                                    </div>
                                    <div class="d-flex align-items-center gap-2 small">
                                        <span class="ps-tag ps-tag-ochre">{{ str_repeat('★', (int) $rev->rating) }} {{ $rev->rating }}/5</span>
                                        <span class="ps-muted">{{ $rev->reviewed_at?->format('d M Y') }}</span>
                                    </div>
                                </div>
                                @if($rev->review_text)
                                    <p class="small mb-0 mt-1">{{ $rev->review_text }}</p>
                                @else
                                    <div class="small ps-muted mt-1">Rated {{ $rev->rating }}/5 stars after completed visit.</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            {{-- 3-Mode Consultation Fees + Booking Gate --}}
            <div class="ps-frame p-4">
                <h2 class="ps-serif fs-4 mb-3">Consultation Fees</h2>

                <div class="d-grid gap-2 mb-3">
                    <div class="p-3 rounded-3 d-flex justify-content-between align-items-center" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                        <div>
                            <div class="fw-semibold small">In-Clinic</div>
                            <div class="small ps-muted">Pay fee at Clinic</div>
                        </div>
                        <div class="fw-bold">{{ $vet->offers_clinic ? '৳'.$vet->clinic_fee : 'Not Offered' }}</div>
                    </div>
                    <div class="p-3 rounded-3 d-flex justify-content-between align-items-center" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                        <div>
                            <div class="fw-semibold small">Online Tele-Vet</div>
                            <div class="small ps-muted">Pre-paid online</div>
                        </div>
                        <div class="fw-bold">{{ $vet->offers_online ? '৳'.$vet->online_fee : 'Not Offered' }}</div>
                    </div>
                    <div class="p-3 rounded-3 d-flex justify-content-between align-items-center" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                        <div>
                            <div class="fw-semibold small">Home Visit</div>
                            <div class="small ps-muted">Pay fee at visit</div>
                        </div>
                        <div class="fw-bold">{{ $vet->offers_home_visit ? '৳'.$vet->home_visit_fee : 'Not Offered' }}</div>
                    </div>
                </div>

                <div class="p-3 rounded-3 small mb-3" style="background:var(--ps-sage-tint);color:var(--ps-pine);">
                    <strong>৳100 Booking Deposit</strong> required online to lock a Time Window (0% platform commission on Vet fees).
                </div>

                @if(! $vet->isAcceptingBookings())
                    <button type="button" class="btn ps-btn-outline w-100" disabled>Currently Not Accepting New Bookings</button>
                @else
                    @guest
                        <a href="{{ route('login', ['redirect' => '/owner/book/'.$vet->id]) }}" class="btn ps-btn-pine w-100">
                            Sign In to Book →
                        </a>
                        <div class="small ps-muted text-center mt-2">
                            New here? <a href="{{ route('register') }}" style="color:var(--ps-pine);">Create a Pet Parent account</a>
                        </div>
                    @else
                        @if(auth()->user()->role === 'owner')
                            <a href="{{ route('owner.book', $vet) }}" class="btn ps-btn-pine w-100">
                                Book Appointment →
                            </a>
                        @else
                            <div class="alert border-0 small mb-0 text-center" style="background:var(--ps-sand);color:var(--ps-ink);">
                                Pet Parent Account Required to Book
                            </div>
                        @endif
                    @endguest
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
