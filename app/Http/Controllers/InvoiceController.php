<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function show(Invoice $invoice): View
    {
        $invoice->load(['appointment.pet', 'appointment.owner', 'appointment.vet.vetProfile']);
        $appointment = $invoice->appointment;
        $user = Auth::user();

        $authorized = $user && (
            $user->role === 'admin'
            || ($user->role === 'owner' && (int) $appointment->owner_id === (int) $user->id)
            || ($user->role === 'vet' && (int) $appointment->vet_id === (int) $user->id)
        );

        abort_unless($authorized, 403, 'You are not authorized to view this Invoice.');

        return view('invoices.show', [
            'invoice' => $invoice,
            'appointment' => $appointment,
            'vetProfile' => $appointment->vet->vetProfile,
        ]);
    }
}
