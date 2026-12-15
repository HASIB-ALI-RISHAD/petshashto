@extends('layouts.portal')

@section('title', 'Support Desk — '.($isVet ? 'Veterinarian Portal' : 'Pet Parent Portal'))

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">{{ $isVet ? 'VETERINARIAN SUPPORT DESK' : 'PET PARENT SUPPORT DESK' }}</span>
        <h1 class="ps-serif fs-2 mb-0">Support Desk</h1>
        <div class="small ps-muted">
            @if($isVet)
                Submit clinic, listing, bug, or Appointment support requests directly to Petshashto Admin.
            @else
                Pet Parents cannot self-cancel or self-reschedule confirmed slots. Submit Appointment disputes, refund inquiries, or Clinic questions to Admin here.
            @endif
        </div>
    </div>
</div>

{{-- Submit New Support Ticket --}}
<div class="ps-frame p-4 mb-4">
    <h2 class="ps-serif fs-4 mb-3">Open a Support Ticket</h2>
    <form method="POST" action="{{ route($storeRoute) }}">
        @csrf
        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Category</label>
                <select name="category" class="form-select" required>
                    @foreach($categories as $category)
                        <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-7">
                <label class="form-label small fw-semibold">Linked Appointment (Optional)</label>
                <select name="appointment_id" class="form-select">
                    <option value="">— General Inquiry (No Linked Appointment) —</option>
                    @foreach($appointments as $appt)
                        <option value="{{ $appt->id }}" @selected((string) old('appointment_id') === (string) $appt->id)>
                            {{ $appt->booking_code }} · {{ $appt->pet->name }}@if($appt->pet->trashed()) (Archived)@endif · {{ $appt->appointment_date?->format('d M Y') }} · {{ $appt->statusLabel() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Subject</label>
                <input type="text" name="subject" value="{{ old('subject') }}" class="form-control" maxlength="150" placeholder="Short summary of your request or dispute" required>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Details</label>
                <textarea name="message" rows="3" class="form-control" maxlength="2000" placeholder="Explain what happened, preferred dates/Clinic if applicable, or exact details for Admin review..." required>{{ old('message') }}</textarea>
            </div>
            <div class="col-12 d-flex justify-content-end">
                <button type="submit" class="btn ps-btn-pine px-4">Submit Ticket</button>
            </div>
        </div>
    </form>
</div>

{{-- Submitted Support Tickets --}}
<div class="ps-frame p-4">
    <h2 class="ps-serif fs-4 mb-3">Your Support Tickets ({{ $tickets->count() }})</h2>
    @if($tickets->isEmpty())
        <div class="p-3 rounded-3 small ps-muted" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
            No support tickets submitted yet. Use the form above whenever you need Admin assistance.
        </div>
    @else
        <div class="d-grid gap-3">
            @foreach($tickets as $ticket)
                <div class="p-3 rounded-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <strong style="color:var(--ps-pine);">{{ $ticket->ticket_code }}</strong>
                                <span class="ps-tag ps-tag-sand">{{ $ticket->category }}</span>
                                <span class="ps-tag {{ $ticket->statusBadgeClass() }}">{{ $ticket->statusLabel() }}</span>
                            </div>
                            <h3 class="fs-6 fw-semibold mb-0">{{ $ticket->subject }}</h3>
                        </div>
                        <div class="small ps-muted">{{ $ticket->created_at?->format('M d, Y h:i A') }}</div>
                    </div>

                    @if($ticket->appointment)
                        @php $appt = $ticket->appointment; @endphp
                        <div class="small mb-2 px-2 py-1 rounded-2 bg-white border d-inline-block" style="border-color:rgba(20,49,41,0.12) !important;">
                            Linked Appointment: <strong>{{ $appt->booking_code }}</strong>
                            · {{ $appt->pet->name }}@if($appt->pet->trashed()) <span class="ps-tag ps-tag-sand">(Archived)</span>@endif
                            · {{ $appt->consultModeLabel() }}
                            · {{ $appt->appointment_date?->format('d M Y') }} ({{ $appt->time_window }})
                            · <span class="ps-tag {{ $appt->statusBadgeClass() }}">{{ $appt->statusLabel() }}</span>
                        </div>
                    @endif

                    <p class="small mb-0">{{ $ticket->message }}</p>

                    @if($ticket->admin_resolution_note)
                        <div class="mt-3 p-3 rounded-3 small" style="background:var(--ps-sage-tint);border:1px solid rgba(20,49,41,0.18);">
                            <div class="fw-bold mb-1" style="color:var(--ps-pine);">
                                <i class="bi bi-shield-check me-1"></i>Admin Resolution Note
                            </div>
                            <div>{{ $ticket->admin_resolution_note }}</div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
