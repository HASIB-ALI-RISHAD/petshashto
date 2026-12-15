@extends('layouts.portal')

@section('title', 'Book Appointment — '.$vet->user->name)

@section('portal_content')
<div class="mb-3">
    <a href="{{ route('vets.show', $vet) }}" class="small fw-semibold text-decoration-none" style="color:var(--ps-pine);">
        ← Back to {{ $vet->user->name }}'s Profile
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="ps-frame p-4">
            <span class="ps-tag ps-tag-pine mb-2">STRICTLY BOOK-ONLY · LIVE SLOT LOCKING</span>
            <h1 class="ps-serif fs-2 mb-1">Book an Appointment</h1>
            <p class="small ps-muted mb-4">
                Select an active Pet Passport, Care Mode, and open Time Window with <strong>{{ $vet->user->name }}</strong> ({{ $vet->clinic_name }}).
            </p>

            @if($pets->isEmpty())
                <div class="p-4 rounded-3" style="background:var(--ps-ochre-tint);border:1px solid rgba(201,123,36,0.3);">
                    <strong class="d-block mb-1">No Active Pet Passports Found</strong>
                    <div class="small mb-3">Create an active Pet Passport before booking an Appointment.</div>
                    <a href="{{ route('owner.pets.index') }}" class="btn btn-sm ps-btn-pine">Add Pet Passport →</a>
                </div>
            @else
                <form method="POST" action="{{ route('owner.book.store', $vet) }}" id="booking-form">
                    @csrf

                    {{-- 1. Pet Passport + Accepted Species Guard --}}
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Select Active Pet Passport</label>
                        <select name="pet_id" id="booking-pet" class="form-select" required>
                            @foreach($pets as $pet)
                                <option
                                    value="{{ $pet->id }}"
                                    data-species="{{ $pet->species }}"
                                    @selected((int) old('pet_id', $selectedPetId) === (int) $pet->id)
                                >
                                    {{ $pet->name }} ({{ $pet->species }} · {{ $pet->breed }})
                                </option>
                            @endforeach
                        </select>
                        <div id="species-mismatch-alert" class="alert border-0 rounded-3 small mt-2 d-none" style="background:var(--ps-crimson-tint);color:var(--ps-crimson);">
                            <strong>Accepted Species Mismatch:</strong> This Veterinarian accepts {{ implode(', ', $acceptedSpecies) }}. Please pick a compatible Pet Passport or browse another Clinic.
                        </div>
                    </div>

                    {{-- 2. Care Mode --}}
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Care Mode</label>
                        <div class="row g-2">
                            @php
                                $modeMeta = [
                                    'clinic' => ['label' => 'In-Clinic', 'fee' => $vet->clinic_fee, 'hint' => 'Vet fee paid at Clinic'],
                                    'online' => ['label' => 'Online Tele-Vet', 'fee' => $vet->online_fee, 'hint' => 'Pre-paid online + meeting link'],
                                    'home' => ['label' => 'Home Visit', 'fee' => $vet->home_visit_fee, 'hint' => 'Vet fee paid at visit'],
                                ];
                            @endphp
                            @foreach($offeredModes as $mode)
                                <div class="col-md-4">
                                    <label class="d-block p-3 rounded-3 h-100" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);cursor:pointer;">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <span class="fw-semibold small">
                                                <input
                                                    type="radio"
                                                    name="consult_mode"
                                                    value="{{ $mode }}"
                                                    class="form-check-input me-1 js-mode-radio"
                                                    data-fee="{{ $modeMeta[$mode]['fee'] }}"
                                                    @checked(old('consult_mode', $defaultMode) === $mode)
                                                >
                                                {{ $modeMeta[$mode]['label'] }}
                                            </span>
                                            <strong class="small">৳{{ number_format($modeMeta[$mode]['fee']) }}</strong>
                                        </div>
                                        <div class="small ps-muted">{{ $modeMeta[$mode]['hint'] }}</div>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 3. Date & Live Per-Window Slot Availability --}}
                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Appointment Date (Today – 30 Days)</label>
                            <input
                                type="date"
                                name="appointment_date"
                                id="booking-date"
                                value="{{ old('appointment_date', $selectedDate) }}"
                                min="{{ $minDate }}"
                                max="{{ $maxDate }}"
                                class="form-control"
                                required
                            >
                            <div class="form-text small">Working days: {{ implode(', ', $vet->workingDaysList()) }}</div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Time Window (Live Remaining Slots)</label>
                            <div id="availability-status" class="small ps-muted mb-2">
                                @if(! $initialAvailability['open_weekday'])
                                    <span class="fw-semibold" style="color:var(--ps-crimson);">Clinic closed on {{ $initialAvailability['weekday'] }}. Please choose another date.</span>
                                @else
                                    Showing live remaining slots for {{ $initialAvailability['date'] }} ({{ $initialAvailability['weekday'] }}).
                                @endif
                            </div>
                            <div id="time-windows-container" class="d-grid gap-2">
                                @php $pickedInitialWindow = false; @endphp
                                @foreach($initialAvailability['windows'] as $win)
                                    @php
                                        $disabled = $win['is_full'];
                                        $shouldCheck = old('time_window')
                                            ? old('time_window') === $win['window']
                                            : (! $disabled && ! $pickedInitialWindow);
                                        if ($shouldCheck) {
                                            $pickedInitialWindow = true;
                                        }
                                    @endphp
                                    <label class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);opacity:{{ $disabled ? '0.6' : '1' }};cursor:{{ $disabled ? 'not-allowed' : 'pointer' }};">
                                        <span class="small fw-semibold">
                                            <input
                                                type="radio"
                                                name="time_window"
                                                value="{{ $win['window'] }}"
                                                class="form-check-input me-2"
                                                @disabled($disabled)
                                                @checked($shouldCheck)
                                                required
                                            >
                                            {{ $win['window'] }}
                                        </span>
                                        <span class="ps-tag {{ $disabled ? 'ps-tag-crimson' : 'ps-tag-pine' }}">
                                            {{ $disabled ? ($initialAvailability['open_weekday'] ? 'FULL' : 'Closed') : $win['remaining'].' of '.$win['capacity'].' left' }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- 4. Visit Reason & Symptoms --}}
                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Visit Reason</label>
                            <select name="visit_reason" class="form-select" required>
                                @foreach($visitReasons as $reason)
                                    <option value="{{ $reason }}" @selected(old('visit_reason', $defaultReason) === $reason)>{{ $reason }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Symptoms &amp; Clinical Notes</label>
                            <textarea name="symptoms" rows="2" class="form-control" placeholder="Describe appetite, fever, vomiting, duration, or routine checkup goals..." required>{{ old('symptoms') }}</textarea>
                        </div>
                    </div>

                    {{-- 5. Payment Method --}}
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Simulated Checkout Method</label>
                        <div class="row g-2">
                            @foreach($paymentMethods as $method)
                                <div class="col-4">
                                    <label class="d-flex align-items-center gap-2 p-2 px-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);cursor:pointer;">
                                        <input type="radio" name="payment_method" value="{{ $method }}" class="form-check-input" @checked(old('payment_method', 'bKash') === $method)>
                                        <span class="small fw-semibold">{{ $method }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 6. Strictly Book-Only / Non-Refundable Policy Acknowledgment --}}
                    <div class="p-3 rounded-3 mb-3" style="background:var(--ps-ochre-tint);border:1px solid rgba(201,123,36,0.3);">
                        <div class="small mb-2">
                            <strong>Final-Booking Policy:</strong> Appointments cannot be cancelled or rescheduled by Pet Parents. The flat <strong>৳{{ $bookingDeposit }} Booking Deposit</strong> is non-refundable except when a Veterinarian cancels or Admin intervenes via Support Desk.
                        </div>
                        <div class="form-check">
                            <input type="checkbox" name="policy_ack" value="1" id="policy-ack" class="form-check-input" @checked(old('policy_ack')) required>
                            <label class="form-check-label small fw-semibold" for="policy-ack">
                                I understand this Appointment is strictly book-only and the ৳{{ $bookingDeposit }} Booking Deposit is non-refundable.
                            </label>
                        </div>
                    </div>

                    <button type="submit" id="submit-booking-btn" class="btn ps-btn-pine px-4">
                        Confirm &amp; Lock Time Window
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="col-lg-4">
        <div class="ps-frame p-4 mb-3">
            <h2 class="ps-serif fs-4 mb-2">Fee Split Summary</h2>
            <div class="small ps-muted mb-3">0% platform commission on Veterinarian consultation fees.</div>

            <div class="p-3 rounded-3 mb-2" style="background:var(--ps-sage-tint);">
                <div class="small fw-bold text-uppercase mb-1" style="color:var(--ps-pine);">Paid Online Now</div>
                <div class="d-flex justify-content-between small">
                    <span>Booking Deposit</span>
                    <span>৳{{ $bookingDeposit }}</span>
                </div>
                <div class="d-flex justify-content-between small" id="summary-online-fee-row" style="display:none !important;">
                    <span>Tele-Vet Consultation Fee</span>
                    <span id="summary-online-fee">৳0</span>
                </div>
                <hr class="my-2" style="border-color:rgba(20,49,41,0.16);">
                <div class="d-flex justify-content-between fw-bold" style="color:var(--ps-pine);">
                    <span>Total Paid Online</span>
                    <span id="summary-paid-online">৳{{ $bookingDeposit }}</span>
                </div>
            </div>

            <div class="p-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                <div class="small fw-bold text-uppercase ps-muted mb-1">Due at Visit</div>
                <div class="d-flex justify-content-between fw-bold">
                    <span>Veterinarian Fee</span>
                    <span id="summary-due-visit">৳{{ $vet->feeForMode($defaultMode) }}</span>
                </div>
            </div>
        </div>

        <div class="ps-frame p-4">
            <h3 class="ps-serif fs-5 mb-2">Clinic &amp; Accepted Species</h3>
            <div class="small fw-semibold">{{ $vet->clinic_name }}</div>
            <div class="small ps-muted mb-2">{{ $vet->clinic_address }} · {{ $vet->thana_area }}, {{ $vet->district }}</div>
            <div class="d-flex flex-wrap gap-1">
                @foreach($acceptedSpecies as $sp)
                    <span class="ps-tag ps-tag-pine">{{ $sp }}</span>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const acceptedSpecies = @json($acceptedSpecies);
    const bookingDeposit = @json($bookingDeposit);
    const availabilityUrl = @json(route('vets.availability', $vet));

    const petSelect = document.getElementById('booking-pet');
    const mismatchAlert = document.getElementById('species-mismatch-alert');
    const submitBtn = document.getElementById('submit-booking-btn');
    const dateInput = document.getElementById('booking-date');
    const windowsContainer = document.getElementById('time-windows-container');
    const availabilityStatus = document.getElementById('availability-status');

    function syncSpeciesGuard() {
        if (!petSelect || !mismatchAlert || !submitBtn) return;
        const selectedOption = petSelect.options[petSelect.selectedIndex];
        const species = selectedOption ? selectedOption.dataset.species : '';
        const allowed = acceptedSpecies.includes(species);
        mismatchAlert.classList.toggle('d-none', allowed);
        submitBtn.disabled = !allowed;
    }

    function syncFeeSummary() {
        const checked = document.querySelector('.js-mode-radio:checked');
        if (!checked) return;
        const mode = checked.value;
        const fee = Number(checked.dataset.fee || 0);
        const onlineFeeRow = document.getElementById('summary-online-fee-row');
        const onlineFeeVal = document.getElementById('summary-online-fee');
        const paidOnline = document.getElementById('summary-paid-online');
        const dueVisit = document.getElementById('summary-due-visit');

        if (mode === 'online') {
            onlineFeeRow.style.removeProperty('display');
            onlineFeeVal.textContent = '৳' + fee;
            paidOnline.textContent = '৳' + (bookingDeposit + fee);
            dueVisit.textContent = '৳0 (Pre-paid)';
        } else {
            onlineFeeRow.style.setProperty('display', 'none', 'important');
            paidOnline.textContent = '৳' + bookingDeposit;
            dueVisit.textContent = '৳' + fee;
        }
    }

    async function refreshAvailability() {
        if (!dateInput || !windowsContainer || !availabilityStatus) return;
        const date = dateInput.value;
        if (!date) return;

        try {
            const response = await fetch(availabilityUrl + '?date=' + encodeURIComponent(date), {
                headers: { 'Accept': 'application/json' },
            });
            const payload = await response.json();
            if (!response.ok) {
                availabilityStatus.innerHTML = '<span class="fw-semibold" style="color:var(--ps-crimson);">' + (payload.message || 'Invalid date selected.') + '</span>';
                windowsContainer.innerHTML = '';
                return;
            }

            availabilityStatus.innerHTML = payload.open_weekday
                ? 'Showing live remaining slots for ' + payload.date + ' (' + payload.weekday + ').'
                : '<span class="fw-semibold" style="color:var(--ps-crimson);">Clinic closed on ' + payload.weekday + '. Please choose another date.</span>';

            windowsContainer.innerHTML = '';
            let pickedFirst = false;

            payload.windows.forEach(function (win) {
                const disabled = Boolean(win.is_full);
                const label = document.createElement('label');
                label.className = 'd-flex justify-content-between align-items-center p-2 px-3 rounded-3';
                label.style.background = 'var(--ps-canvas)';
                label.style.border = '1px solid rgba(20,49,41,0.14)';
                label.style.opacity = disabled ? '0.6' : '1';
                label.style.cursor = disabled ? 'not-allowed' : 'pointer';

                const left = document.createElement('span');
                left.className = 'small fw-semibold';
                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'time_window';
                radio.value = win.window;
                radio.className = 'form-check-input me-2';
                radio.required = true;
                radio.disabled = disabled;
                if (!disabled && !pickedFirst) {
                    radio.checked = true;
                    pickedFirst = true;
                }
                left.appendChild(radio);
                left.appendChild(document.createTextNode(win.window));

                const badge = document.createElement('span');
                badge.className = 'ps-tag ' + (disabled ? 'ps-tag-crimson' : 'ps-tag-pine');
                badge.textContent = disabled
                    ? (payload.open_weekday ? 'FULL' : 'Closed')
                    : (win.remaining + ' of ' + win.capacity + ' left');

                label.appendChild(left);
                label.appendChild(badge);
                windowsContainer.appendChild(label);
            });
        } catch (err) {
            availabilityStatus.textContent = 'Could not load live slot counts.';
        }
    }

    if (petSelect) {
        petSelect.addEventListener('change', syncSpeciesGuard);
        syncSpeciesGuard();
    }
    document.querySelectorAll('.js-mode-radio').forEach(function (el) {
        el.addEventListener('change', syncFeeSummary);
    });
    syncFeeSummary();

    if (dateInput) {
        dateInput.addEventListener('change', refreshAvailability);
    }
});
</script>
@endpush
