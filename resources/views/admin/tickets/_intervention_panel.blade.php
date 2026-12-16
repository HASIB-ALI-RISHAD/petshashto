<div class="mt-3 p-3 rounded-3 bg-white border" style="border-color:rgba(20,49,41,0.16) !important;">
    <div class="small fw-bold text-uppercase mb-2" style="color:var(--ps-pine);letter-spacing:0.05em;">
        Direct Appointment Intervention ({{ $appt->booking_code }})
    </div>
    <div class="row g-3">
        {{-- 1. Reassign Vet --}}
        <div class="col-lg-4">
            <form method="POST" action="{{ route('admin.appointments.intervene', $appt) }}" class="p-2 rounded-2 h-100" style="background:var(--ps-canvas);">
                @csrf
                <input type="hidden" name="action" value="reassign_vet">
                @if(isset($ticket) && $ticket)
                    <input type="hidden" name="support_ticket_id" value="{{ $ticket->id }}">
                @endif
                <div class="small fw-semibold mb-1">1. Reassign Vet</div>
                <div class="small ps-muted mb-2">Active Vet · matching species &amp; mode · deposit carries forward.</div>
                <select name="target_vet_profile_id" class="form-select form-select-sm mb-2 js-reassign-vet-select" required>
                    <option value="">Select target Veterinarian…</option>
                    @foreach($activeVets as $candidateVet)
                        @if((int) $candidateVet->user_id !== (int) $appt->vet_id)
                            <option
                                value="{{ $candidateVet->id }}"
                                data-windows="{{ json_encode($candidateVet->timeWindowsList()) }}"
                            >
                                {{ $candidateVet->user->name }} · {{ $candidateVet->thana_area }} ({{ implode('/', $candidateVet->speciesList()) }})
                            </option>
                        @endif
                    @endforeach
                </select>
                <div class="row g-1 mb-2">
                    <div class="col-6">
                        <input
                            type="date"
                            name="appointment_date"
                            min="{{ now()->toDateString() }}"
                            max="{{ now()->addDays(\App\Support\PetshashtoTaxonomy::BOOKING_HORIZON_DAYS)->toDateString() }}"
                            value="{{ $appt->appointment_date?->toDateString() }}"
                            class="form-control form-control-sm"
                        >
                    </div>
                    <div class="col-6">
                        <input
                            type="text"
                            name="time_window"
                            value="{{ $appt->time_window }}"
                            class="form-control form-control-sm js-reassign-window-input"
                            placeholder="Time Window"
                        >
                    </div>
                </div>
                @if(isset($ticket) && $ticket)
                    <input
                        type="text"
                        name="admin_resolution_note"
                        maxlength="2000"
                        class="form-control form-control-sm mb-2"
                        placeholder="Optional ticket resolution note"
                    >
                @endif
                <button type="submit" class="btn btn-sm ps-btn-outline w-100">Reassign Vet</button>
            </form>
        </div>

        {{-- 2. Force-Reschedule --}}
        <div class="col-lg-4">
            <form method="POST" action="{{ route('admin.appointments.intervene', $appt) }}" class="p-2 rounded-2 h-100" style="background:var(--ps-canvas);">
                @csrf
                <input type="hidden" name="action" value="force_reschedule">
                @if(isset($ticket) && $ticket)
                    <input type="hidden" name="support_ticket_id" value="{{ $ticket->id }}">
                @endif
                <div class="small fw-semibold mb-1">2. Force-Reschedule</div>
                <div class="small ps-muted mb-2">Checks capacity; deposit carries forward unchanged.</div>
                <input
                    type="date"
                    name="appointment_date"
                    min="{{ now()->toDateString() }}"
                    max="{{ now()->addDays(\App\Support\PetshashtoTaxonomy::BOOKING_HORIZON_DAYS)->toDateString() }}"
                    value="{{ $appt->appointment_date?->toDateString() }}"
                    class="form-control form-control-sm mb-2"
                    required
                >
                @php
                    $currentVetWindows = $appt->vet?->vetProfile?->timeWindowsList() ?? \App\Support\PetshashtoTaxonomy::DEFAULT_TIME_WINDOWS;
                @endphp
                <select name="time_window" class="form-select form-select-sm mb-2" required>
                    @foreach($currentVetWindows as $win)
                        <option value="{{ $win }}" @selected($appt->time_window === $win)>{{ $win }}</option>
                    @endforeach
                </select>
                @if(isset($ticket) && $ticket)
                    <input
                        type="text"
                        name="admin_resolution_note"
                        maxlength="2000"
                        class="form-control form-control-sm mb-2"
                        placeholder="Optional ticket resolution note"
                    >
                @endif
                <button type="submit" class="btn btn-sm ps-btn-outline w-100">Force-Reschedule</button>
            </form>
        </div>

        {{-- 3. Cancel & Refund Deposit --}}
        <div class="col-lg-4">
            <form method="POST" action="{{ route('admin.appointments.intervene', $appt) }}" class="p-2 rounded-2 h-100" style="background:var(--ps-crimson-tint);">
                @csrf
                <input type="hidden" name="action" value="cancel_refund">
                @if(isset($ticket) && $ticket)
                    <input type="hidden" name="support_ticket_id" value="{{ $ticket->id }}">
                @endif
                <div class="small fw-semibold mb-1" style="color:var(--ps-crimson);">3. Cancel &amp; Refund Deposit</div>
                <div class="small ps-muted mb-2">Marks Invoice refunded &amp; restores Promo Code eligibility.</div>
                <input
                    type="text"
                    name="cancellation_reason"
                    maxlength="255"
                    class="form-control form-control-sm mb-2"
                    placeholder="Required Admin reason"
                    required
                >
                @if(isset($ticket) && $ticket)
                    <input
                        type="text"
                        name="admin_resolution_note"
                        maxlength="2000"
                        class="form-control form-control-sm mb-2"
                        placeholder="Optional ticket resolution note"
                    >
                @endif
                <button type="submit" class="btn btn-sm btn-outline-danger w-100">Cancel &amp; Refund Deposit</button>
            </form>
        </div>
    </div>
</div>
