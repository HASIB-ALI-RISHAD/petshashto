<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\SupportTicket;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $isVet = $user->role === 'vet';

        $tickets = $user->supportTickets()
            ->with(['appointment.pet', 'appointment.owner', 'appointment.vet.vetProfile'])
            ->latest()
            ->get();

        $appointments = Appointment::query()
            ->with(['pet', 'owner', 'vet.vetProfile'])
            ->where($isVet ? 'vet_id' : 'owner_id', $user->id)
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return view('support.tickets', [
            'isVet' => $isVet,
            'tickets' => $tickets,
            'appointments' => $appointments,
            'categories' => PetshashtoTaxonomy::SUPPORT_TICKET_CATEGORIES,
            'storeRoute' => $isVet ? 'vet.tickets.store' : 'owner.tickets.store',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $isVet = $user->role === 'vet';

        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(PetshashtoTaxonomy::SUPPORT_TICKET_CATEGORIES)],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
            'subject' => ['required', 'string', 'min:4', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $appointmentId = null;
        if (! empty($validated['appointment_id'])) {
            $appointment = Appointment::query()->findOrFail((int) $validated['appointment_id']);
            $ownerColumn = $isVet ? 'vet_id' : 'owner_id';
            abort_unless((int) $appointment->{$ownerColumn} === (int) $user->id, 403);
            $appointmentId = $appointment->id;
        }

        $ticket = SupportTicket::create([
            'ticket_code' => SupportTicket::generateTicketCode(),
            'user_id' => $user->id,
            'appointment_id' => $appointmentId,
            'category' => $validated['category'],
            'subject' => trim($validated['subject']),
            'message' => trim($validated['message']),
            'status' => 'open',
        ]);

        return redirect()
            ->route($isVet ? 'vet.tickets.index' : 'owner.tickets.index')
            ->with('success', "Support Ticket {$ticket->ticket_code} submitted to Admin Dispute Desk.");
    }
}
