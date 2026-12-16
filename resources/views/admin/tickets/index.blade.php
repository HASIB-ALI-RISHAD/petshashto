@extends('layouts.portal')

@section('title', 'Dispute Desk & Direct Intervention — Admin Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">ADMIN DISPUTE DESK · DIRECT INTERVENTION</span>
        <h1 class="ps-serif fs-2 mb-0">Support Tickets &amp; Appointment Intervention</h1>
        <div class="small ps-muted">
            Resolve Pet Parent and Veterinarian support requests or execute Reassign Vet, Force-Reschedule, and Cancel &amp; Refund Deposit.
        </div>
    </div>
</div>

{{-- Status Filter Pills --}}
<div class="d-flex flex-wrap gap-2 mb-4">
    @php
        $filters = [
            'all' => "All ({$counts['all']})",
            'open' => "Open ({$counts['open']})",
            'in_progress' => "In Progress ({$counts['in_progress']})",
            'resolved' => "Resolved ({$counts['resolved']})",
        ];
    @endphp
    @foreach($filters as $key => $label)
        <a
            href="{{ route('admin.tickets.index', $key === 'all' ? [] : ['status' => $key]) }}"
            class="btn btn-sm {{ $statusFilter === $key ? 'ps-btn-pine' : 'ps-btn-outline' }}"
        >
            {{ $label }}
        </a>
    @endforeach
</div>

{{-- Support Tickets Inbox --}}
<div class="d-grid gap-4 mb-5">
    @forelse($tickets as $ticket)
        <div class="ps-frame p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <strong style="color:var(--ps-pine);">{{ $ticket->ticket_code }}</strong>
                        <span class="ps-tag ps-tag-sand">{{ $ticket->category }}</span>
                        <span class="ps-tag {{ $ticket->statusBadgeClass() }}">{{ $ticket->statusLabel() }}</span>
                        <span class="ps-tag ps-tag-sand">{{ $ticket->user->role === 'vet' ? 'Veterinarian' : 'Pet Parent' }}</span>
                    </div>
                    <h2 class="ps-serif fs-4 mb-0">{{ $ticket->subject }}</h2>
                    <div class="small ps-muted">Submitted by <strong>{{ $ticket->user->name }}</strong> ({{ $ticket->user->email }}) · {{ $ticket->created_at?->format('M d, Y h:i A') }}</div>
                </div>
            </div>

            <p class="small mt-2 mb-3">{{ $ticket->message }}</p>

            @if($ticket->appointment)
                @php $appt = $ticket->appointment; @endphp
                <div class="p-3 rounded-3 mb-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small">
                            <strong>{{ $appt->booking_code }}</strong>
                            · Pet: <strong>{{ $appt->pet->name }}</strong> ({{ $appt->pet->species }})@if($appt->pet->trashed()) <span class="ps-tag ps-tag-sand">(Archived)</span>@endif
                            · Pet Parent: {{ $appt->owner->name }}
                            · Vet: <strong>{{ $appt->vet->name }}</strong>
                            · {{ $appt->consultModeLabel() }}
                            · {{ $appt->appointment_date?->format('d M Y') }} ({{ $appt->time_window }})
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="ps-tag {{ $appt->statusBadgeClass() }}">{{ $appt->statusLabel() }}</span>
                            @if($appt->invoice)
                                <a href="{{ route('invoices.show', $appt->invoice) }}" class="btn btn-sm ps-btn-outline">
                                    Invoice ({{ ucfirst($appt->invoice->payment_status) }})
                                </a>
                            @endif
                        </div>
                    </div>

                    @if($appt->isActionable())
                        @include('admin.tickets._intervention_panel', ['appt' => $appt, 'activeVets' => $activeVets, 'ticket' => $ticket])
                    @endif
                </div>
            @endif

            {{-- Admin Resolution Form --}}
            <form method="POST" action="{{ route('admin.tickets.resolve', $ticket) }}" class="pt-3 border-top" style="border-color:rgba(20,49,41,0.12) !important;">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Ticket Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="resolved" @selected($ticket->status === 'resolved' || $ticket->status === 'open')>Resolved</option>
                            <option value="in_progress" @selected($ticket->status === 'in_progress')>In Progress</option>
                            <option value="open">Open</option>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Admin Resolution Note</label>
                        <input
                            type="text"
                            name="admin_resolution_note"
                            value="{{ old('admin_resolution_note', $ticket->admin_resolution_note) }}"
                            class="form-control form-control-sm"
                            maxlength="2000"
                            placeholder="Record the resolution note visible to the submitter"
                            required
                        >
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-sm ps-btn-pine w-100">Save Resolution</button>
                    </div>
                </div>
            </form>
        </div>
    @empty
        <div class="ps-frame p-4 small ps-muted">
            No support tickets match the selected filter.
        </div>
    @endforelse
</div>

{{-- Direct Intervention on Any Active Appointment --}}
<div class="ps-frame p-4">
    <h2 class="ps-serif fs-4 mb-2">Active Appointments Eligible for Direct Intervention ({{ $actionableAppointments->count() }})</h2>
    <div class="small ps-muted mb-3">
        Execute Reassign Vet, Force-Reschedule, or Cancel &amp; Refund Deposit on any active confirmed or in-progress Appointment even without a linked Support Ticket.
    </div>
    @forelse($actionableAppointments as $appt)
        <details class="p-3 rounded-3 mb-2" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            <summary class="small fw-semibold" style="cursor:pointer;">
                {{ $appt->booking_code }} · {{ $appt->pet->name }} ({{ $appt->pet->species }}) · Pet Parent: {{ $appt->owner->name }} · Vet: {{ $appt->vet->name }} · {{ $appt->appointment_date?->format('d M Y') }} ({{ $appt->time_window }}) · {{ $appt->consultModeLabel() }}
            </summary>
            @include('admin.tickets._intervention_panel', ['appt' => $appt, 'activeVets' => $activeVets])
        </details>
    @empty
        <div class="small ps-muted">No active confirmed or in-progress Appointments at the moment.</div>
    @endforelse
</div>

<script>
document.addEventListener('change', function (event) {
    const select = event.target.closest('.js-reassign-vet-select');
    if (!select) return;
    const option = select.selectedOptions[0];
    const form = select.closest('form');
    const windowInput = form ? form.querySelector('.js-reassign-window-input') : null;
    if (!option || !windowInput || !option.dataset.windows) return;
    try {
        const windows = JSON.parse(option.dataset.windows);
        if (Array.isArray(windows) && windows.length > 0 && !windows.includes(windowInput.value)) {
            windowInput.value = windows[0];
        }
    } catch (_) {}
});
</script>
@endsection
