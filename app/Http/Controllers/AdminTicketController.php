<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\SupportTicket;
use App\Models\VetProfile;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminTicketController extends Controller
{
    public function index(Request $request): View
    {
        $rawStatus = $request->query('status', 'all');
        $statusFilter = is_string($rawStatus) ? $rawStatus : 'all';
        if (! in_array($statusFilter, ['all', ...PetshashtoTaxonomy::SUPPORT_TICKET_STATUSES], true)) {
            $statusFilter = 'all';
        }

        $tickets = SupportTicket::query()
            ->with([
                'user',
                'appointment.pet',
                'appointment.owner',
                'appointment.vet.vetProfile',
                'appointment.invoice',
            ])
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 ELSE 3 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $activeVets = VetProfile::query()
            ->discoverable()
            ->with(['user', 'acceptedSpecies'])
            ->orderBy('clinic_name')
            ->get();

        $actionableAppointments = Appointment::query()
            ->with(['pet', 'owner', 'vet.vetProfile', 'invoice'])
            ->whereIn('status', PetshashtoTaxonomy::ACTIONABLE_APPOINTMENT_STATUSES)
            ->orderBy('appointment_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $counts = [
            'all' => SupportTicket::query()->count(),
            'open' => SupportTicket::query()->where('status', 'open')->count(),
            'in_progress' => SupportTicket::query()->where('status', 'in_progress')->count(),
            'resolved' => SupportTicket::query()->where('status', 'resolved')->count(),
        ];

        return view('admin.tickets.index', [
            'tickets' => $tickets,
            'statusFilter' => $statusFilter,
            'counts' => $counts,
            'activeVets' => $activeVets,
            'actionableAppointments' => $actionableAppointments,
        ]);
    }

    public function resolve(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(PetshashtoTaxonomy::SUPPORT_TICKET_STATUSES)],
            'admin_resolution_note' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $ticket->update([
            'status' => $validated['status'] ?? 'resolved',
            'admin_resolution_note' => trim($validated['admin_resolution_note']),
        ]);

        return redirect()
            ->route('admin.tickets.index')
            ->with('success', "Support Ticket {$ticket->ticket_code} updated ({$ticket->statusLabel()}).");
    }

    public function intervene(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(PetshashtoTaxonomy::ADMIN_INTERVENTION_ACTIONS)],
            'support_ticket_id' => ['nullable', 'integer', 'exists:support_tickets,id'],
            'admin_resolution_note' => ['nullable', 'string', 'min:3', 'max:2000'],
        ]);

        $action = $validated['action'];

        if ($action === 'reassign_vet') {
            return $this->handleReassignVet($request, $appointment);
        }

        if ($action === 'force_reschedule') {
            return $this->handleForceReschedule($request, $appointment);
        }

        return $this->handleCancelRefund($request, $appointment);
    }

    private function handleReassignVet(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'target_vet_profile_id' => ['required', 'integer', 'exists:vet_profiles,id'],
            'appointment_date' => ['nullable', 'date_format:Y-m-d'],
            'time_window' => ['nullable', 'string', 'max:60'],
        ]);

        $targetVetName = DB::transaction(function () use ($request, $appointment, $validated): string {
            $targetVet = VetProfile::query()
                ->with(['user', 'acceptedSpecies'])
                ->whereKey((int) $validated['target_vet_profile_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAppointment = Appointment::query()
                ->with(['pet', 'invoice'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedAppointment->isActionable()) {
                throw ValidationException::withMessages([
                    'action' => 'Only confirmed or in-progress Appointments can be intervened on.',
                ]);
            }

            if (! $targetVet->isAcceptingBookings()) {
                throw ValidationException::withMessages([
                    'target_vet_profile_id' => 'Target Veterinarian is suspended or has an expired Listing Plan.',
                ]);
            }

            if ((int) $targetVet->user_id === (int) $lockedAppointment->vet_id) {
                throw ValidationException::withMessages([
                    'target_vet_profile_id' => 'Choose a different Veterinarian to reassign this Appointment.',
                ]);
            }

            if (! in_array($lockedAppointment->pet->species, $targetVet->speciesList(), true)) {
                throw ValidationException::withMessages([
                    'target_vet_profile_id' => "Selected Veterinarian does not accept {$lockedAppointment->pet->species} patients.",
                ]);
            }

            if (! $targetVet->offersMode($lockedAppointment->consult_mode)) {
                throw ValidationException::withMessages([
                    'target_vet_profile_id' => "Selected Veterinarian does not offer {$lockedAppointment->consultModeLabel()} care.",
                ]);
            }

            $targetDate = ! empty($validated['appointment_date'])
                ? Carbon::createFromFormat('Y-m-d', $validated['appointment_date'])->startOfDay()
                : $lockedAppointment->appointment_date->copy()->startOfDay();

            $targetWindow = ! empty($validated['time_window'])
                ? $validated['time_window']
                : $lockedAppointment->time_window;

            $targetVet->assertScheduleWindowAvailable($targetDate, $targetWindow, $lockedAppointment->id);

            $lockedAppointment->update([
                'vet_id' => $targetVet->user_id,
                'appointment_date' => $targetDate->toDateString(),
                'time_window' => $targetWindow,
            ]);

            $this->applyOptionalTicketResolution($request, $lockedAppointment);

            return $targetVet->user->name;
        });

        return redirect()
            ->route('admin.tickets.index')
            ->with('success', "Appointment {$appointment->booking_code} reassigned to {$targetVetName}; paid Booking Deposit carried forward.");
    }

    private function handleForceReschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'appointment_date' => ['required', 'date_format:Y-m-d'],
            'time_window' => ['required', 'string', 'max:60'],
        ]);

        $targetDate = Carbon::createFromFormat('Y-m-d', $validated['appointment_date'])->startOfDay();

        DB::transaction(function () use ($request, $appointment, $targetDate, $validated): void {
            $lockedAppointment = Appointment::with('invoice')
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedAppointment->isActionable()) {
                throw ValidationException::withMessages([
                    'action' => 'Only confirmed or in-progress Appointments can be rescheduled.',
                ]);
            }

            $vetProfile = VetProfile::query()
                ->where('user_id', $lockedAppointment->vet_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Re-read inside the transaction in case a concurrent reassignment mutated vet_id before lock acquisition.
            $lockedAppointment = Appointment::with('invoice')
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $vetProfile->user_id !== (int) $lockedAppointment->vet_id) {
                if (! $lockedAppointment->isActionable()) {
                    throw ValidationException::withMessages([
                        'action' => 'Only confirmed or in-progress Appointments can be rescheduled.',
                    ]);
                }

                $vetProfile = VetProfile::query()
                    ->where('user_id', $lockedAppointment->vet_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $vetProfile->assertScheduleWindowAvailable($targetDate, $validated['time_window'], $lockedAppointment->id);

            $lockedAppointment->update([
                'appointment_date' => $targetDate->toDateString(),
                'time_window' => $validated['time_window'],
            ]);

            $this->applyOptionalTicketResolution($request, $lockedAppointment);
        });

        return redirect()
            ->route('admin.tickets.index')
            ->with('success', "Appointment {$appointment->booking_code} force-rescheduled; paid Booking Deposit carried forward.");
    }

    private function handleCancelRefund(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $appointment, $validated): void {
            $lockedAppointment = Appointment::query()
                ->with(['invoice', 'promoCodeRedemption'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedAppointment->isActionable()) {
                throw ValidationException::withMessages([
                    'action' => 'Only confirmed or in-progress Appointments can be cancelled and refunded.',
                ]);
            }

            $lockedAppointment->cancelAndRefund('admin', $validated['cancellation_reason']);
            $this->applyOptionalTicketResolution($request, $lockedAppointment);
        });

        return redirect()
            ->route('admin.tickets.index')
            ->with('success', "Appointment {$appointment->booking_code} cancelled by Admin Intervention; Invoice marked refunded and Promo Code eligibility restored.");
    }

    private function applyOptionalTicketResolution(Request $request, Appointment $lockedAppointment): void
    {
        $ticketId = $request->input('support_ticket_id');
        $note = trim((string) $request->input('admin_resolution_note', ''));

        if (empty($ticketId) || $note === '') {
            return;
        }

        $ticket = SupportTicket::query()
            ->whereKey((int) $ticketId)
            ->lockForUpdate()
            ->first();

        if (! $ticket || (int) $ticket->appointment_id !== (int) $lockedAppointment->id) {
            return;
        }

        $ticket->update([
            'status' => 'resolved',
            'admin_resolution_note' => $note,
        ]);
    }
}
