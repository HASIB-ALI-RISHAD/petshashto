<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class VetProfile extends Model
{
    protected $fillable = [
        'user_id',
        'photo_path',
        'degree',
        'specialty',
        'clinic_name',
        'district',
        'thana_area',
        'clinic_address',
        'offers_clinic',
        'clinic_fee',
        'offers_online',
        'online_fee',
        'offers_home_visit',
        'home_visit_fee',
        'available_days',
        'available_windows',
        'slots_per_window',
        'is_suspended',
        'listing_plan_type',
        'listing_expires_at',
        'bio',
    ];

    protected function casts(): array
    {
        return [
            'offers_clinic' => 'boolean',
            'offers_online' => 'boolean',
            'offers_home_visit' => 'boolean',
            'is_suspended' => 'boolean',
            'available_windows' => 'array',
            'listing_expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function acceptedSpecies(): HasMany
    {
        return $this->hasMany(VetAcceptedSpecies::class, 'vet_profile_id');
    }

    public function clinicServices(): HasMany
    {
        return $this->hasMany(VetClinicService::class, 'vet_profile_id');
    }

    public function favoritedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorite_vets', 'vet_profile_id', 'user_id')
            ->withPivot('created_at');
    }

    public function listingPayments(): HasMany
    {
        return $this->hasMany(VetListingPayment::class, 'vet_profile_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function verifiedReviewsQuery(): Builder
    {
        return Appointment::query()
            ->where('vet_id', $this->user_id)
            ->where('status', 'completed')
            ->whereNotNull('rating');
    }

    /**
     * Compute the next +30-day Listing Plan coverage window (stacking when unexpired, fresh start when expired).
     *
     * @return array{starts_at: Carbon, ends_at: Carbon}
     */
    public function nextListingCycleWindow(?Carbon $referenceNow = null): array
    {
        $now = ($referenceNow ?? now())->copy();
        $startsAt = ($this->listing_expires_at !== null && $this->listing_expires_at->greaterThan($now))
            ? $this->listing_expires_at->copy()
            : $now;

        return [
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(PetshashtoTaxonomy::LISTING_PLAN_CYCLE_DAYS),
        ];
    }

    /**
     * Renew Listing Plan by +30 days inside a row-locked transaction (stacking when unexpired, fresh start when expired).
     */
    public function renewListingPlan(string $paymentMethod): VetListingPayment
    {
        return $this->extendListingCycle(
            entryType: 'renewal',
            amountBdt: PetshashtoTaxonomy::LISTING_PLAN_MONTHLY_FEE_BDT,
            paymentMethod: $paymentMethod,
            grantedByAdminId: null,
            note: '30-day Listing Plan renewal via simulated '.$paymentMethod.' checkout.',
            listingPlanType: 'paid',
        );
    }

    /**
     * Grant a complimentary +30-day Listing Plan extension by Admin logged at ৳0 (never counted as revenue).
     */
    public function grantListingPlanByAdmin(int $adminUserId, ?string $note = null): VetListingPayment
    {
        $cleanNote = trim((string) ($note ?? ''));

        return $this->extendListingCycle(
            entryType: 'admin_grant',
            amountBdt: 0,
            paymentMethod: 'Admin Grant',
            grantedByAdminId: $adminUserId,
            note: $cleanNote !== '' ? $cleanNote : 'Complimentary +30 days Listing Plan grant by Admin.',
            listingPlanType: null,
        );
    }

    private function extendListingCycle(
        string $entryType,
        int $amountBdt,
        string $paymentMethod,
        ?int $grantedByAdminId,
        string $note,
        ?string $listingPlanType,
    ): VetListingPayment {
        $payment = DB::transaction(function () use (
            $entryType,
            $amountBdt,
            $paymentMethod,
            $grantedByAdminId,
            $note,
            $listingPlanType,
        ): VetListingPayment {
            $locked = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            $now = now();
            $window = $locked->nextListingCycleWindow($now);

            $updates = ['listing_expires_at' => $window['ends_at']];
            if ($listingPlanType !== null) {
                $updates['listing_plan_type'] = $listingPlanType;
            }
            $locked->update($updates);

            return VetListingPayment::create([
                'vet_profile_id' => $locked->id,
                'entry_type' => $entryType,
                'amount_bdt' => $amountBdt,
                'days_added' => PetshashtoTaxonomy::LISTING_PLAN_CYCLE_DAYS,
                'payment_method' => $paymentMethod,
                'period_starts_at' => $window['starts_at'],
                'period_ends_at' => $window['ends_at'],
                'granted_by_admin_id' => $grantedByAdminId,
                'note' => $note,
                'created_at' => $now,
            ]);
        });

        $this->refresh();

        return $payment;
    }

    /**
     * Publicly discoverable practitioners: never suspended and unexpired Listing Plan.
     */
    public function scopeDiscoverable(Builder $query): Builder
    {
        return $query
            ->where('is_suspended', false)
            ->where('listing_expires_at', '>', now());
    }

    /**
     * Derive Trial, Active, Expired, or Suspended status live from listing_expires_at (zero cron).
     */
    public function listingStatus(): string
    {
        if ($this->is_suspended) {
            return 'Suspended';
        }

        return $this->listingPlanStatus();
    }

    /**
     * Derive Trial, Active, or Expired Listing Plan status independent of moderation suspension.
     */
    public function listingPlanStatus(): string
    {
        if ($this->listing_expires_at === null || $this->listing_expires_at->lessThanOrEqualTo(now())) {
            return 'Expired';
        }

        return $this->listing_plan_type === 'paid' ? 'Active' : 'Trial';
    }

    public function isAcceptingBookings(): bool
    {
        return ! $this->is_suspended
            && $this->listing_expires_at !== null
            && $this->listing_expires_at->greaterThan(now());
    }

    public function daysRemaining(): int
    {
        if (! $this->listing_expires_at || $this->listing_expires_at->lessThanOrEqualTo(now())) {
            return 0;
        }

        return (int) ceil(now()->diffInSeconds($this->listing_expires_at) / 86400);
    }

    /**
     * @return list<string>
     */
    public function speciesList(): array
    {
        $selected = $this->acceptedSpecies->pluck('species')->all();

        return array_values(array_intersect(PetshashtoTaxonomy::SPECIES, $selected));
    }

    /**
     * @return list<string>
     */
    public function servicesList(): array
    {
        $selected = $this->clinicServices->pluck('service')->all();

        return array_values(array_intersect(PetshashtoTaxonomy::CLINIC_SERVICES, $selected));
    }

    /**
     * @return list<string>
     */
    public function workingDaysList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->available_days))));
    }

    /**
     * @return list<string>
     */
    public function timeWindowsList(): array
    {
        $windows = $this->available_windows;
        if (! is_array($windows) || $windows === []) {
            return PetshashtoTaxonomy::DEFAULT_TIME_WINDOWS;
        }

        return array_values($windows);
    }

    public function dailyCapacity(): int
    {
        return count($this->timeWindowsList()) * (int) $this->slots_per_window;
    }

    public function isWorkingOnDate(Carbon $date): bool
    {
        return in_array($date->format('D'), $this->workingDaysList(), true);
    }

    public function offersMode(string $mode): bool
    {
        return match ($mode) {
            'clinic' => (bool) $this->offers_clinic,
            'online' => (bool) $this->offers_online,
            'home' => (bool) $this->offers_home_visit,
            default => false,
        };
    }

    public function feeForMode(string $mode): int
    {
        return match ($mode) {
            'clinic' => (int) $this->clinic_fee,
            'online' => (int) $this->online_fee,
            'home' => (int) $this->home_visit_fee,
            default => 0,
        };
    }

    /**
     * @return list<string>
     */
    public function offeredModes(): array
    {
        return array_values(array_filter(
            PetshashtoTaxonomy::CONSULT_MODES,
            fn (string $mode): bool => $this->offersMode($mode)
        ));
    }

    public function firstOpenWorkingDate(Carbon $today, Carbon $maxDate): Carbon
    {
        $cursor = $today->copy();
        while ($cursor->lessThanOrEqualTo($maxDate)) {
            if ($this->isWorkingOnDate($cursor)) {
                return $cursor;
            }
            $cursor->addDay();
        }

        return $today->copy();
    }

    /**
     * @return array<string, int>
     */
    public function activeSlotCountsForDate(Carbon $date, ?int $excludeAppointmentId = null): array
    {
        return Appointment::query()
            ->where('vet_id', $this->user_id)
            ->where('appointment_date', $date->toDateString())
            ->whereIn('status', PetshashtoTaxonomy::ACTIVE_SLOT_STATUSES)
            ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
            ->selectRaw('time_window, COUNT(*) as aggregate')
            ->groupBy('time_window')
            ->pluck('aggregate', 'time_window')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    public function bookedSlotsCountFor(Carbon $date, string $timeWindow, ?int $excludeAppointmentId = null): int
    {
        return $this->activeSlotCountsForDate($date, $excludeAppointmentId)[$timeWindow] ?? 0;
    }

    /**
     * Validate that the target date lies within the 30-day booking horizon, falls on a working day,
     * belongs to configured Time Windows, and still has open slot capacity.
     */
    public function assertScheduleWindowAvailable(
        Carbon $targetDate,
        string $timeWindow,
        ?int $excludeAppointmentId = null,
    ): void {
        $normalizedDate = $targetDate->copy()->startOfDay();
        $today = now()->startOfDay();
        $maxDate = $today->copy()->addDays(PetshashtoTaxonomy::BOOKING_HORIZON_DAYS);

        if ($normalizedDate->lessThan($today) || $normalizedDate->greaterThan($maxDate)) {
            throw ValidationException::withMessages([
                'appointment_date' => 'Target date must be between today and 30 days ahead.',
            ]);
        }

        if (! $this->isWorkingOnDate($normalizedDate)) {
            throw ValidationException::withMessages([
                'appointment_date' => 'The Clinic is closed on '.$normalizedDate->format('l').'. Please select a working day.',
            ]);
        }

        if (! in_array($timeWindow, $this->timeWindowsList(), true)) {
            throw ValidationException::withMessages([
                'time_window' => 'Selected Time Window is not configured for this Veterinarian.',
            ]);
        }

        $bookedCount = $this->bookedSlotsCountFor($normalizedDate, $timeWindow, $excludeAppointmentId);
        if ($bookedCount >= (int) $this->slots_per_window) {
            throw ValidationException::withMessages([
                'time_window' => 'Selected Time Window is already FULL on that date.',
            ]);
        }
    }

    /**
     * Compute live per-Time-Window capacity, booked count, remaining slots, and full flag for a date.
     *
     * @return array{
     *     date: string,
     *     weekday: string,
     *     open_weekday: bool,
     *     accepting_bookings: bool,
     *     total_remaining: int,
     *     windows: list<array{window: string, capacity: int, booked: int, remaining: int, is_full: bool}>
     * }
     */
    public function availabilityForDate(Carbon $date): array
    {
        $dateString = $date->toDateString();
        $openWeekday = $this->isWorkingOnDate($date);
        $capacity = (int) $this->slots_per_window;
        $bookedByWindow = $this->activeSlotCountsForDate($date);

        $windows = [];
        $totalRemaining = 0;

        foreach ($this->timeWindowsList() as $windowName) {
            $booked = $bookedByWindow[$windowName] ?? 0;
            $remaining = $openWeekday ? max(0, $capacity - $booked) : 0;
            $totalRemaining += $remaining;

            $windows[] = [
                'window' => $windowName,
                'capacity' => $capacity,
                'booked' => $booked,
                'remaining' => $remaining,
                'is_full' => $remaining === 0,
            ];
        }

        return [
            'date' => $dateString,
            'weekday' => $date->format('D'),
            'open_weekday' => $openWeekday,
            'accepting_bookings' => $this->isAcceptingBookings(),
            'total_remaining' => $totalRemaining,
            'windows' => $windows,
        ];
    }

    public function remainingSlotsForDate(Carbon $date): int
    {
        return $this->availabilityForDate($date)['total_remaining'];
    }

    public function lowestOfferedFee(?string $mode = null): int
    {
        if ($mode === 'clinic' && $this->offers_clinic) {
            return (int) $this->clinic_fee;
        }
        if ($mode === 'online' && $this->offers_online) {
            return (int) $this->online_fee;
        }
        if ($mode === 'home' && $this->offers_home_visit) {
            return (int) $this->home_visit_fee;
        }

        $fees = [];
        if ($this->offers_clinic) {
            $fees[] = (int) $this->clinic_fee;
        }
        if ($this->offers_online) {
            $fees[] = (int) $this->online_fee;
        }
        if ($this->offers_home_visit) {
            $fees[] = (int) $this->home_visit_fee;
        }

        return $fees !== [] ? min($fees) : (int) $this->clinic_fee;
    }

    public function photoUrl(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        return Storage::disk('public')->url($this->photo_path);
    }

    public function initials(): string
    {
        return $this->user ? $this->user->initials() : 'DR';
    }

    /**
     * @param  list<string>  $species
     */
    public function syncAcceptedSpecies(array $species): void
    {
        $clean = array_values(array_unique(array_intersect($species, PetshashtoTaxonomy::SPECIES)));
        $this->acceptedSpecies()->delete();
        foreach ($clean as $item) {
            $this->acceptedSpecies()->create(['species' => $item]);
        }
    }

    /**
     * @param  list<string>  $services
     */
    public function syncClinicServices(array $services): void
    {
        $clean = array_values(array_unique(array_intersect($services, PetshashtoTaxonomy::CLINIC_SERVICES)));
        $this->clinicServices()->delete();
        foreach ($clean as $item) {
            $this->clinicServices()->create(['service' => $item]);
        }
    }
}
