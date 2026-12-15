<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\VetProfile;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AppointmentBookingController extends Controller
{
    public function index(): View
    {
        $appointments = Auth::user()
            ->ownerAppointments()
            ->with(['pet', 'vet.vetProfile', 'invoice'])
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->get();

        return view('owner.appointments.index', [
            'appointments' => $appointments,
        ]);
    }

    public function availability(Request $request, VetProfile $vet): JsonResponse
    {
        $date = $this->parseDateWithinHorizon((string) $request->query('date', ''));
        if (! $date) {
            return response()->json([
                'message' => 'Selected date must be a valid YYYY-MM-DD date between today and 30 days ahead.',
            ], 422);
        }

        return response()->json($vet->availabilityForDate($date));
    }

    public function create(Request $request, VetProfile $vet): View|RedirectResponse
    {
        if (! $vet->isAcceptingBookings()) {
            return redirect()
                ->route('vets.show', $vet)
                ->with('error', 'This Veterinarian is currently not accepting new Appointments.');
        }

        $vet->load(['user', 'acceptedSpecies', 'clinicServices']);
        $pets = Auth::user()->pets()->orderBy('name')->get();

        $today = now()->startOfDay();
        $maxDate = $today->copy()->addDays(PetshashtoTaxonomy::BOOKING_HORIZON_DAYS);

        $requestedDate = $this->parseDateWithinHorizon((string) $request->query('date', ''));
        $selectedDate = $requestedDate ?? $vet->firstOpenWorkingDate($today, $maxDate);

        $offeredModes = $vet->offeredModes();
        $requestedMode = (string) $request->query('consult_mode', '');
        $defaultMode = in_array($requestedMode, $offeredModes, true)
            ? $requestedMode
            : ($offeredModes[0] ?? 'clinic');

        $requestedReason = (string) $request->query('visit_reason', '');
        $defaultReason = in_array($requestedReason, PetshashtoTaxonomy::VISIT_REASONS, true)
            ? $requestedReason
            : PetshashtoTaxonomy::VISIT_REASONS[0];

        $selectedPetId = (int) $request->query('pet_id', 0);
        if (! $pets->contains('id', $selectedPetId)) {
            $accepted = $vet->speciesList();
            $compatiblePet = $pets->first(fn (Pet $pet): bool => in_array($pet->species, $accepted, true));
            $selectedPetId = $compatiblePet ? (int) $compatiblePet->id : (int) ($pets->first()?->id ?? 0);
        }

        return view('owner.appointments.create', [
            'vet' => $vet,
            'pets' => $pets,
            'acceptedSpecies' => $vet->speciesList(),
            'offeredModes' => $offeredModes,
            'visitReasons' => PetshashtoTaxonomy::VISIT_REASONS,
            'paymentMethods' => PetshashtoTaxonomy::PAYMENT_METHODS,
            'bookingDeposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'minDate' => $today->toDateString(),
            'maxDate' => $maxDate->toDateString(),
            'selectedDate' => $selectedDate->toDateString(),
            'selectedPetId' => $selectedPetId,
            'defaultMode' => $defaultMode,
            'defaultReason' => $defaultReason,
            'initialAvailability' => $vet->availabilityForDate($selectedDate),
        ]);
    }

    public function store(Request $request, VetProfile $vet): RedirectResponse
    {
        $validated = $request->validate([
            'pet_id' => ['required', 'integer'],
            'consult_mode' => ['required', 'string', Rule::in(PetshashtoTaxonomy::CONSULT_MODES)],
            'visit_reason' => ['required', 'string', Rule::in(PetshashtoTaxonomy::VISIT_REASONS)],
            'appointment_date' => ['required', 'date_format:Y-m-d'],
            'time_window' => ['required', 'string', 'max:60'],
            'symptoms' => ['required', 'string', 'max:1500'],
            'payment_method' => ['required', 'string', Rule::in(PetshashtoTaxonomy::PAYMENT_METHODS)],
            'policy_ack' => ['accepted'],
        ], [
            'policy_ack.accepted' => 'You must acknowledge the strictly book-only and non-refundable Booking Deposit policy before checkout.',
        ]);

        $pet = Pet::withTrashed()->find((int) $validated['pet_id']);
        abort_if(! $pet || (int) $pet->owner_id !== (int) Auth::id(), 403);

        if ($pet->trashed()) {
            throw ValidationException::withMessages([
                'pet_id' => 'Archived Pet Passports cannot book new Appointments. Restore the pet first.',
            ]);
        }

        $appointmentDate = $this->parseDateWithinHorizon($validated['appointment_date']);
        if (! $appointmentDate) {
            throw ValidationException::withMessages([
                'appointment_date' => 'Appointment date must be between today and 30 days ahead.',
            ]);
        }

        $invoice = DB::transaction(function () use ($vet, $pet, $validated, $appointmentDate): Invoice {
            $lockedVet = VetProfile::query()
                ->with(['user', 'acceptedSpecies'])
                ->whereKey($vet->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedVet->isAcceptingBookings()) {
                throw ValidationException::withMessages([
                    'vet' => 'This Veterinarian is currently not accepting new Appointments.',
                ]);
            }

            if (! in_array($pet->species, $lockedVet->speciesList(), true)) {
                throw ValidationException::withMessages([
                    'pet_id' => "{$pet->name} ({$pet->species}) is not in this Veterinarian's Accepted Species list.",
                ]);
            }

            if (! $lockedVet->offersMode($validated['consult_mode'])) {
                throw ValidationException::withMessages([
                    'consult_mode' => 'This Veterinarian does not offer the selected Care Mode.',
                ]);
            }

            if (! $lockedVet->isWorkingOnDate($appointmentDate)) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'The Clinic is closed on '.$appointmentDate->format('l').'. Please select a working day.',
                ]);
            }

            if (! in_array($validated['time_window'], $lockedVet->timeWindowsList(), true)) {
                throw ValidationException::withMessages([
                    'time_window' => 'The selected Time Window is not configured for this Veterinarian.',
                ]);
            }

            $bookedCount = $lockedVet->bookedSlotsCountFor($appointmentDate, $validated['time_window']);

            if ($bookedCount >= (int) $lockedVet->slots_per_window) {
                throw ValidationException::withMessages([
                    'time_window' => 'That Time Window is now FULL. Please select another Time Window or date.',
                ]);
            }

            $bookingCode = $this->generateUniqueBookingCode();
            $onlineMeetingLink = $validated['consult_mode'] === 'online'
                ? 'https://meet.petshashto.bd/room/'.strtolower($bookingCode)
                : null;

            $appointment = Appointment::create([
                'booking_code' => $bookingCode,
                'pet_id' => $pet->id,
                'owner_id' => Auth::id(),
                'vet_id' => $lockedVet->user_id,
                'consult_mode' => $validated['consult_mode'],
                'visit_reason' => $validated['visit_reason'],
                'appointment_date' => $appointmentDate->toDateString(),
                'time_window' => $validated['time_window'],
                'symptoms' => trim($validated['symptoms']),
                'triage_level' => 'ROUTINE',
                'ai_triage_json' => null,
                'online_meeting_link' => $onlineMeetingLink,
                'status' => 'confirmed',
            ]);

            $deposit = PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT;
            $vetFee = $lockedVet->feeForMode($validated['consult_mode']);
            $onlinePaidAmount = $validated['consult_mode'] === 'online'
                ? $deposit + $vetFee
                : $deposit;
            $dueAtVisitAmount = $validated['consult_mode'] === 'online'
                ? 0
                : $vetFee;

            return Invoice::create([
                'invoice_no' => $this->generateUniqueInvoiceNo(),
                'appointment_id' => $appointment->id,
                'booking_deposit' => $deposit,
                'promo_code_snapshot' => null,
                'promo_discount' => 0,
                'vet_fee' => $vetFee,
                'online_paid_amount' => $onlinePaidAmount,
                'due_at_visit_amount' => $dueAtVisitAmount,
                'payment_method' => $validated['payment_method'],
                'payment_status' => 'paid',
                'refunded_at' => null,
            ]);
        });

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', 'Appointment confirmed! Your slot is locked and your split Invoice is ready.');
    }

    private function parseDateWithinHorizon(string $dateStr): ?Carbon
    {
        $trimmed = trim($dateStr);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $trimmed);
        } catch (\Throwable) {
            return null;
        }

        if (! $parsed || $parsed->format('Y-m-d') !== $trimmed) {
            return null;
        }

        $date = $parsed->startOfDay();
        $today = now()->startOfDay();
        $maxDate = $today->copy()->addDays(PetshashtoTaxonomy::BOOKING_HORIZON_DAYS);

        if ($date->lessThan($today) || $date->greaterThan($maxDate)) {
            return null;
        }

        return $date;
    }

    private function generateUniqueBookingCode(): string
    {
        do {
            $code = 'PS-'.strtoupper(Str::random(6));
        } while (Appointment::where('booking_code', $code)->exists());

        return $code;
    }

    private function generateUniqueInvoiceNo(): string
    {
        do {
            $number = 'INV-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
        } while (Invoice::where('invoice_no', $number)->exists());

        return $number;
    }
}
