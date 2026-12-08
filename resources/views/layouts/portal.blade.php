@extends('layouts.app')

@section('content')
@php
    $role = auth()->user()->role;
    $portalLabel = match ($role) {
        'admin' => 'Admin Portal',
        'vet' => 'Veterinarian Portal',
        default => 'Pet Parent Portal',
    };
    $links = match ($role) {
        'admin' => [
            ['route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'bi-bar-chart', 'label' => 'Overview & KPIs'],
            ['route' => 'admin.vets.index', 'active' => 'admin.vets.*', 'icon' => 'bi-hospital', 'label' => 'Veterinarians & Listings'],
            ['route' => 'admin.promos.index', 'active' => 'admin.promos.*', 'icon' => 'bi-ticket-perforated', 'label' => 'Promo Codes'],
            ['route' => 'admin.tickets.index', 'active' => 'admin.tickets.*', 'icon' => 'bi-shield-check', 'label' => 'Dispute Desk'],
        ],
        'vet' => [
            ['route' => 'vet.dashboard', 'active' => 'vet.dashboard', 'icon' => 'bi-clipboard2-pulse', 'label' => 'Patient Queue'],
            ['route' => 'vet.settings', 'active' => 'vet.settings*', 'icon' => 'bi-sliders', 'label' => 'Clinic & Schedule'],
            ['route' => 'vet.listing', 'active' => 'vet.listing*', 'icon' => 'bi-credit-card', 'label' => 'Listing Plan'],
            ['route' => 'vet.tickets.index', 'active' => 'vet.tickets.*', 'icon' => 'bi-life-preserver', 'label' => 'Support Desk'],
        ],
        default => [
            ['route' => 'owner.dashboard', 'active' => 'owner.dashboard', 'icon' => 'bi-grid', 'label' => 'Overview'],
            ['route' => 'owner.pets.index', 'active' => 'owner.pets.*', 'icon' => 'bi-heart-pulse', 'label' => 'Pet Passports'],
            ['route' => 'owner.appointments.index', 'active' => 'owner.appointments.*', 'icon' => 'bi-calendar-event', 'label' => 'Appointments'],
            ['route' => 'owner.care-plans.index', 'active' => 'owner.care-plans.*', 'icon' => 'bi-check2-square', 'label' => 'Care Checklists'],
            ['route' => 'owner.tickets.index', 'active' => 'owner.tickets.*', 'icon' => 'bi-life-preserver', 'label' => 'Support Desk'],
        ],
    };
@endphp

<div class="container py-4">
    <div class="d-flex flex-column flex-lg-row gap-4">
        <aside class="ps-sidebar ps-frame p-3 align-self-start no-print">
            <div class="small text-uppercase fw-bold px-2 mb-2" style="font-size:0.7rem;color:var(--ps-muted);letter-spacing:0.08em;">
                {{ $portalLabel }}
            </div>
            <div class="d-grid gap-1">
                @foreach($links as $link)
                    <a href="{{ route($link['route']) }}" class="ps-rail-link {{ request()->routeIs($link['active']) ? 'active' : '' }}">
                        <i class="bi {{ $link['icon'] }}"></i>
                        <span>{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </div>
            <hr class="my-3" style="border-color:rgba(20,49,41,0.12);">
            <div class="px-2 small ps-muted">
                <div class="fw-semibold" style="color:var(--ps-ink);">{{ auth()->user()->name }}</div>
                <div class="text-truncate">{{ auth()->user()->email }}</div>
            </div>
        </aside>

        <main class="flex-grow-1 min-w-0">
            @yield('portal_content')
        </main>
    </div>
</div>
@endsection
