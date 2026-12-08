<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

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

        return (int) now()->diffInDays($this->listing_expires_at);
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
     * @param list<string> $species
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
     * @param list<string> $services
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
