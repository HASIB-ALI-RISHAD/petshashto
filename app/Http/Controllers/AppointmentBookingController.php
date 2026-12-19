<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\PromoCode;
use App\Models\PromoCodeRedemption;
use App\Models\VetProfile;
use App\Services\GeminiVetService;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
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
            ->with(['pet', 'vet.vetProfile', 'invoice', 'medicalRecord'])
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->get();

        return view('owner.appointments.index', [
            'appointments' => $appointments,
        ]);
    }

    public function availability(Request $request, VetProfile $vet): JsonResponse
    {
        $rawDate = $request->query('date', '');
        $date = is_string($rawDate) ? $this->parseDateWithinHorizon($rawDate) : null;
        if (! $date) {
            return response()->json([
                'message' => 'Selected date must be a valid YYYY-MM-DD date between today and 30 days ahead.',
            ], 422);
        }

        return response()->json($vet->availabilityForDate($date));
    }

    public function validatePromo(Request $request): JsonResponse
    {
        $rawCode = $request->input('code', '');
        if (! is_string($rawCode)) {
            return response()->json([
                'valid' => false,
                'code' => '',
                'message' => 'Please enter a valid Promo Code.',
            ], 422);
        }

        $code = PromoCode::normalizeCode($rawCode);
        if ($code === '') {
            return response()->json([
                'valid' => false,
                'code' => '',
                'message' => 'Please enter a Promo Code.',
            ], 422);
        }

        $rawMode = $request->input('consult_mode', 'clinic');
        if (! is_string($rawMode)) {
            return response()->json([
                'valid' => false,
                'code' => $code,
                'message' => 'Invalid Care Mode selected.',
            ], 422);
        }

        $promo = PromoCode::where('code', $code)->first();
        if (! $promo) {
            return response()->json([
                'valid' => false,
                'code' => $code,
                'message' => 'Invalid Promo Code. Please check the spelling and try again.',
            ], 422);
        }

        $rejection = $promo->rejectionReasonForUser((int) Auth::id());
        if ($rejection !== null) {
            return response()->json([
                'valid' => false,
                'code' => $promo->code,
                'message' => $rejection,
            ], 422);
        }

        $deposit = PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT;
        $discountAmount = $promo->calculateDepositDiscount($deposit);

        $consultMode = $rawMode;
        $onlineVetFee = 0;
        $rawVetProfileId = $request->input('vet_profile_id');
        if ($consultMode === 'online' && is_scalar($rawVetProfileId) && $request->filled('vet_profile_id')) {
            $vetProfile = VetProfile::find((int) $rawVetProfileId);
            if ($vetProfile && $vetProfile->offers_online) {
                $onlineVetFee = (int) $vetProfile->online_fee;
            }
        }

        $split = Invoice::calculateFeeSplit($consultMode, $onlineVetFee, $discountAmount, $deposit);

        return response()->json([
            'valid' => true,
            'code' => $promo->code,
            'discount_type' => $promo->discount_type,
            'discount_amount' => $discountAmount,
            'deposit_after_discount' => $split['deposit_after_discount'],
            'online_payable' => $split['online_paid_amount'],
            'message' => $split['deposit_after_discount'] === 0
                ? "Promo Code {$promo->code} applied: ৳{$discountAmount} off Booking Deposit (Promo Waived)."
                : "Promo Code {$promo->code} applied: ৳{$discountAmount} off Booking Deposit.",
        ]);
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

        $rawDate = $request->query('date', '');
        $requestedDate = is_string($rawDate) ? $this->parseDateWithinHorizon($rawDate) : null;
        $selectedDate = $requestedDate ?? $vet->firstOpenWorkingDate($today, $maxDate);

        $offeredModes = $vet->offeredModes();
        $rawMode = $request->query('consult_mode', '');
        $requestedMode = is_string($rawMode) ? $rawMode : '';
        $defaultMode = in_array($requestedMode, $offeredModes, true)
            ? $requestedMode
            : ($offeredModes[0] ?? 'clinic');

        $rawReason = $request->query('visit_reason', '');
        $requestedReason = is_string($rawReason) ? $rawReason : '';
        $defaultReason = in_array($requestedReason, PetshashtoTaxonomy::VISIT_REASONS, true)
            ? $requestedReason
            : PetshashtoTaxonomy::VISIT_REASONS[0];

        $rawPetId = $request->query('pet_id', 0);
        $selectedPetId = is_scalar($rawPetId) ? (int) $rawPetId : 0;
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

    public function store(Request $request, VetProfile $vet, GeminiVetService $gemini): RedirectResponse
    {
        $validated = $request->validate([
            'pet_id' => ['required', 'integer'],
            'consult_mode' => ['required', 'string', Rule::in(PetshashtoTaxonomy::CONSULT_MODES)],
            'visit_reason' => ['required', 'string', Rule::in(PetshashtoTaxonomy::VISIT_REASONS)],
            'appointment_date' => ['required', 'date_format:Y-m-d'],
            'time_window' => ['required', 'string', 'max:60'],
            'symptoms' => ['required', 'string', 'max:1500'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'payment_method' => ['nullable', 'string', Rule::in(array_merge(
                PetshashtoTaxonomy::PAYMENT_METHODS,
                [PetshashtoTaxonomy::PROMO_WAIVED_PAYMENT_METHOD]
            ))],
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

        // Reuse any matching Pre-Visit Symptom Triage preview before opening row locks; otherwise triage once automatically.
        $triageFingerprint = $gemini->triageFingerprint($pet->id, $validated['visit_reason'], $validated['symptoms']);
        $triageSessionKey = "ai_triage_preview.{$triageFingerprint}";
        $triagePayload = $request->session()->get($triageSessionKey);
        if (! is_array($triagePayload) || ! isset($triagePayload['urgency_level'])) {
            $triagePayload = $gemini->triageSymptoms($pet, $validated['visit_reason'], $validated['symptoms']);
            $request->session()->put($triageSessionKey, $triagePayload);
        }

        $maxAttempts = 6;
        $invoice = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $invoice = DB::transaction(function () use ($vet, $pet, $validated, $appointmentDate, $triagePayload): Invoice {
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

                    $lockedVet->assertScheduleWindowAvailable($appointmentDate, $validated['time_window']);

                    $deposit = PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT;
                    $rawPromoCode = PromoCode::normalizeCode((string) ($validated['promo_code'] ?? ''));
                    $lockedPromo = null;
                    $promoDiscount = 0;

                    if ($rawPromoCode !== '') {
                        $lockedPromo = PromoCode::query()
                            ->where('code', $rawPromoCode)
                            ->lockForUpdate()
                            ->first();

                        if (! $lockedPromo) {
                            throw ValidationException::withMessages([
                                'promo_code' => 'Invalid Promo Code. Please check the code or clear it before submitting.',
                            ]);
                        }

                        $redemptionCount = $lockedPromo->redemptions()->count();
                        $rejection = $lockedPromo->rejectionReasonForUser((int) Auth::id(), $redemptionCount);
                        if ($rejection !== null) {
                            throw ValidationException::withMessages([
                                'promo_code' => $rejection,
                            ]);
                        }

                        $promoDiscount = $lockedPromo->calculateDepositDiscount($deposit);
                    }

                    $vetFee = $lockedVet->feeForMode($validated['consult_mode']);
                    $split = Invoice::calculateFeeSplit($validated['consult_mode'], $vetFee, $promoDiscount, $deposit);
                    $onlinePaidAmount = $split['online_paid_amount'];
                    $dueAtVisitAmount = $split['due_at_visit_amount'];

                    if ($onlinePaidAmount === 0) {
                        $paymentMethod = PetshashtoTaxonomy::PROMO_WAIVED_PAYMENT_METHOD;
                    } else {
                        $requestedMethod = (string) ($validated['payment_method'] ?? '');
                        if (! in_array($requestedMethod, PetshashtoTaxonomy::PAYMENT_METHODS, true)) {
                            throw ValidationException::withMessages([
                                'payment_method' => 'Please select a simulated payment method (bKash, Nagad, or Card).',
                            ]);
                        }
                        $paymentMethod = $requestedMethod;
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
                        'triage_level' => (string) ($triagePayload['urgency_level'] ?? 'ROUTINE'),
                        'ai_triage_json' => $triagePayload,
                        'online_meeting_link' => $onlineMeetingLink,
                        'status' => 'confirmed',
                    ]);

                    if ($lockedPromo !== null) {
                        try {
                            PromoCodeRedemption::create([
                                'promo_code_id' => $lockedPromo->id,
                                'user_id' => Auth::id(),
                                'appointment_id' => $appointment->id,
                                'discount_amount' => $promoDiscount,
                                'created_at' => now(),
                            ]);
                        } catch (UniqueConstraintViolationException $e) {
                            throw ValidationException::withMessages([
                                'promo_code' => 'You have already redeemed this Promo Code on another Appointment.',
                            ]);
                        } catch (QueryException $e) {
                            if ($this->isUniqueConstraintException($e)) {
                                throw ValidationException::withMessages([
                                    'promo_code' => 'You have already redeemed this Promo Code on another Appointment.',
                                ]);
                            }

                            throw $e;
                        }
                    }

                    return Invoice::create([
                        'invoice_no' => $this->generateUniqueInvoiceNo(),
                        'appointment_id' => $appointment->id,
                        'booking_deposit' => $deposit,
                        'promo_code_id' => $lockedPromo?->id,
                        'promo_code_snapshot' => $lockedPromo?->code,
                        'promo_discount' => $promoDiscount,
                        'vet_fee' => $vetFee,
                        'online_paid_amount' => $onlinePaidAmount,
                        'due_at_visit_amount' => $dueAtVisitAmount,
                        'payment_method' => $paymentMethod,
                        'payment_status' => 'paid',
                        'refunded_at' => null,
                    ]);
                });

                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($this->isCodeOrInvoiceUniqueException($e) && $attempt < $maxAttempts) {
                    usleep(random_int(15_000, 45_000));

                    continue;
                }

                throw $e;
            } catch (QueryException $e) {
                if ($this->isCodeOrInvoiceUniqueException($e) && $attempt < $maxAttempts) {
                    usleep(random_int(15_000, 45_000));

                    continue;
                }

                if ($this->isTransientLockException($e) && $attempt < $maxAttempts) {
                    usleep(random_int(15_000, 45_000));

                    continue;
                }

                throw $e;
            }
        }

        $request->session()->forget($triageSessionKey);

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', 'Appointment confirmed! Your slot is locked and your split Invoice is ready.');
    }

    public function submitReview(Request $request, Appointment $appointment): RedirectResponse
    {
        abort_unless((int) $appointment->owner_id === (int) Auth::id(), 403);

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'review_text' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($appointment, $validated): void {
            $locked = Appointment::query()
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'completed') {
                throw ValidationException::withMessages([
                    'review' => 'Verified Reviews can only be submitted after a Consultation is completed.',
                ]);
            }

            if ($locked->rating !== null || $locked->reviewed_at !== null) {
                throw ValidationException::withMessages([
                    'review' => 'A Verified Review has already been submitted for this Appointment.',
                ]);
            }

            $reviewText = trim((string) ($validated['review_text'] ?? ''));

            $locked->update([
                'rating' => (int) $validated['rating'],
                'review_text' => $reviewText !== '' ? $reviewText : null,
                'reviewed_at' => now(),
            ]);
        });

        return redirect()
            ->route('owner.appointments.index')
            ->with('success', 'Thank you! Your Verified Review has been published.');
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

    private function isUniqueConstraintException(QueryException $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }

        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return in_array($driverCode, [1062, 2067], true)
            || ($sqlState === '23000' && (str_contains($message, 'unique constraint') || str_contains($message, 'duplicate entry')));
    }

    private function isCodeOrInvoiceUniqueException(QueryException $e): bool
    {
        if (! $this->isUniqueConstraintException($e)) {
            return false;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'booking_code')
            || str_contains($message, 'invoice_no')
            || str_contains($message, 'appointments_booking_code_unique')
            || str_contains($message, 'invoices_invoice_no_unique');
    }

    private function isTransientLockException(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '40001'
            || in_array($driverCode, [5, 6, 1205, 1213], true)
            || str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked')
            || str_contains($message, 'deadlock')
            || str_contains($message, 'lock wait timeout');
    }
}
