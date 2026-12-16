@props([
    'reminder',
])

@if($reminder)
    @php
        $pet = $reminder['pet'];
        $vetUser = $reminder['vet_user'];
        $vetProfile = $reminder['vet_profile'];
        $isOverdue = $reminder['is_overdue'];
        $bg = $isOverdue ? 'var(--ps-crimson-tint)' : 'var(--ps-ochre-tint)';
        $border = $isOverdue ? 'rgba(166,50,40,0.32)' : 'rgba(201,123,36,0.35)';
    @endphp
    <div class="ps-frame p-3 p-lg-4 mb-3" style="background:{{ $bg }};border-color:{{ $border }};">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <span class="ps-tag {{ $isOverdue ? 'ps-tag-crimson' : 'ps-tag-ochre' }}">FOLLOW-UP REMINDER</span>
                    <span class="small fw-semibold" style="color:{{ $isOverdue ? 'var(--ps-crimson)' : 'var(--ps-ink)' }};">
                        {{ $reminder['countdown_label'] }}
                    </span>
                </div>
                <div class="fw-semibold">
                    {{ $pet->name }} is due for a Follow-up with {{ $vetUser?->name ?? 'your Veterinarian' }}
                    @if($vetProfile)
                        <span class="ps-muted fw-normal">— {{ $vetProfile->clinic_name }}</span>
                    @endif
                </div>
                <div class="small ps-muted mt-1">
                    Recommended Follow-Up Date: <strong>{{ $reminder['follow_up_date']->format('D, d M Y') }}</strong>
                    @if(! $reminder['vet_available'])
                        · <span style="color:var(--ps-crimson);">This Veterinarian is currently unavailable for new Appointments.</span>
                    @endif
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                @if($reminder['vet_available'] && $reminder['rebook_url'])
                    <a href="{{ $reminder['rebook_url'] }}" class="btn btn-sm ps-btn-pine px-3">
                        <i class="bi bi-arrow-repeat me-1"></i>1-Click Rebook
                    </a>
                @else
                    <a href="{{ $reminder['fallback_url'] }}" class="btn btn-sm ps-btn-outline px-3">
                        Browse Available Vets →
                    </a>
                @endif
            </div>
        </div>
    </div>
@endif
