<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class Pet extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'owner_id',
        'name',
        'species',
        'breed',
        'dob',
        'age_months',
        'gender',
        'weight_kg',
        'allergies',
        'neutered',
        'microchip_no',
        'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'weight_kg' => 'decimal:2',
            'neutered' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function preventiveRecords(): HasMany
    {
        return $this->hasMany(PreventiveRecord::class, 'pet_id')
            ->orderByDesc('administered_date')
            ->orderByDesc('id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'pet_id');
    }

    public function medicalRecords(): HasMany
    {
        return $this->hasMany(MedicalRecord::class, 'pet_id')
            ->orderByDesc('vet_signed_at')
            ->orderByDesc('id');
    }

    /**
     * Determine whether deleting this pet must soft-delete archive it to preserve historical records.
     */
    public function hasClinicalOrBillingHistory(): bool
    {
        if (Schema::hasTable('appointments') && DB::table('appointments')->where('pet_id', $this->id)->exists()) {
            return true;
        }

        if (Schema::hasTable('medical_records') && DB::table('medical_records')->where('pet_id', $this->id)->exists()) {
            return true;
        }

        return false;
    }

    public function photoUrl(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        return Storage::disk('public')->url($this->photo_path);
    }

    public function monogram(): string
    {
        $first = strtoupper(substr(trim($this->name), 0, 1));

        return $first !== '' ? $first : 'P';
    }

    public function speciesIcon(): string
    {
        return PetshashtoTaxonomy::speciesBadgeIcon($this->species);
    }

    public static function normalizeTimelineFilter(?string $filter): string
    {
        $normalized = trim((string) $filter);

        return in_array($normalized, ['all', 'consultations', 'preventive'], true) ? $normalized : 'all';
    }

    /**
     * Merge completed Consultations and Preventive Records into one reverse-chronological timeline.
     *
     * @return Collection<int, array{
     *     type: 'consultation'|'preventive',
     *     date: Carbon,
     *     sort_date: string,
     *     sort_time: string,
     *     id: int,
     *     record: MedicalRecord|PreventiveRecord
     * }>
     */
    public function unifiedMedicalTimeline(?string $filter = null): Collection
    {
        $timelineFilter = self::normalizeTimelineFilter($filter);

        $consultations = ($this->relationLoaded('medicalRecords')
            ? $this->medicalRecords
            : $this->medicalRecords()->with(['vet.vetProfile', 'appointment'])->get())
            ->map(function (MedicalRecord $record): array {
                $signedAt = ($record->vet_signed_at ?? $record->created_at ?? now())->copy();

                return [
                    'type' => 'consultation',
                    'date' => $signedAt,
                    'sort_date' => $signedAt->toDateString(),
                    'sort_time' => $signedAt->format('H:i:s'),
                    'id' => (int) $record->id,
                    'record' => $record,
                ];
            });

        $preventives = ($this->relationLoaded('preventiveRecords')
            ? $this->preventiveRecords
            : $this->preventiveRecords()->with('vet')->get())
            ->map(function (PreventiveRecord $record): array {
                $adminDate = ($record->administered_date ?? $record->created_at ?? now())->copy();

                return [
                    'type' => 'preventive',
                    'date' => $adminDate,
                    'sort_date' => $adminDate->toDateString(),
                    'sort_time' => '00:00:00',
                    'id' => (int) $record->id,
                    'record' => $record,
                ];
            });

        $merged = $consultations
            ->concat($preventives)
            ->sort(function (array $a, array $b): int {
                $dateCmp = strcmp($b['sort_date'], $a['sort_date']);
                if ($dateCmp !== 0) {
                    return $dateCmp;
                }

                $timeCmp = strcmp($b['sort_time'], $a['sort_time']);
                if ($timeCmp !== 0) {
                    return $timeCmp;
                }

                if ($a['type'] !== $b['type']) {
                    return $a['type'] === 'consultation' ? -1 : 1;
                }

                return $b['id'] <=> $a['id'];
            });

        if ($timelineFilter === 'consultations') {
            $merged = $merged->where('type', 'consultation');
        } elseif ($timelineFilter === 'preventive') {
            $merged = $merged->where('type', 'preventive');
        }

        return $merged->values();
    }

    /**
     * Chronological weight measurements from Consultations, falling back to or appending current Pet Passport weight.
     *
     * @return list<array{date: string, label: string, weight_kg: float, source: string}>
     */
    public function weightTrendPoints(): array
    {
        $records = ($this->relationLoaded('medicalRecords')
            ? $this->medicalRecords
            : $this->medicalRecords()->get())
            ->filter(fn (MedicalRecord $record): bool => $record->recorded_weight_kg !== null)
            ->sortBy([
                fn (MedicalRecord $a, MedicalRecord $b): int => ($a->vet_signed_at?->timestamp ?? 0) <=> ($b->vet_signed_at?->timestamp ?? 0),
                fn (MedicalRecord $a, MedicalRecord $b): int => $a->id <=> $b->id,
            ])
            ->values();

        $points = [];
        foreach ($records as $record) {
            $signed = $record->vet_signed_at ?? now();
            $points[] = [
                'date' => $signed->toDateString(),
                'label' => $signed->format('d M Y'),
                'weight_kg' => (float) $record->recorded_weight_kg,
                'source' => 'Consultation',
            ];
        }

        $currentWeight = (float) $this->weight_kg;
        if ($points === []) {
            $points[] = [
                'date' => now()->toDateString(),
                'label' => 'Passport Baseline',
                'weight_kg' => $currentWeight,
                'source' => 'Pet Passport',
            ];
        } elseif (abs(end($points)['weight_kg'] - $currentWeight) >= 0.01) {
            $points[] = [
                'date' => now()->toDateString(),
                'label' => 'Current Passport',
                'weight_kg' => $currentWeight,
                'source' => 'Pet Passport',
            ];
        }

        return $points;
    }

    /**
     * Compute active Follow-Up Reminder Banner payload within [TODAY - 14d, TODAY + 7d],
     * automatically dismissing once a newer non-cancelled Appointment is booked.
     *
     * @return array{
     *     pet: Pet,
     *     record: MedicalRecord,
     *     vet_user: ?User,
     *     vet_profile: ?VetProfile,
     *     follow_up_date: Carbon,
     *     suggested_date: Carbon,
     *     days_delta: int,
     *     is_overdue: bool,
     *     countdown_label: string,
     *     vet_available: bool,
     *     rebook_mode: ?string,
     *     rebook_url: ?string,
     *     fallback_url: string
     * }|null
     */
    public function activeFollowUpReminder(?Carbon $asOf = null): ?array
    {
        if (! Schema::hasTable('medical_records')) {
            return null;
        }

        $latestRecord = $this->relationLoaded('medicalRecords')
            ? $this->medicalRecords->sortByDesc(fn (MedicalRecord $r): string => ($r->vet_signed_at?->format('Y-m-d H:i:s') ?? '').'-'.str_pad((string) $r->id, 10, '0', STR_PAD_LEFT))->first()
            : $this->medicalRecords()->with(['vet.vetProfile', 'appointment'])->first();

        if (! $latestRecord || ! $latestRecord->follow_up_date) {
            return null;
        }

        $today = ($asOf ?? now())->copy()->startOfDay();
        $followUpDate = $latestRecord->follow_up_date->copy()->startOfDay();
        $daysDelta = (int) round($today->diffInDays($followUpDate, false));

        if (
            $daysDelta < -PetshashtoTaxonomy::FOLLOW_UP_OVERDUE_WINDOW_DAYS
            || $daysDelta > PetshashtoTaxonomy::FOLLOW_UP_UPCOMING_WINDOW_DAYS
        ) {
            return null;
        }

        $signedDate = ($latestRecord->vet_signed_at ?? now())->copy()->startOfDay()->toDateString();

        $hasNewerNonCancelledAppt = $this->appointments()
            ->where('status', '!=', 'cancelled')
            ->where('id', '!=', $latestRecord->appointment_id)
            ->where(function ($q) use ($signedDate, $latestRecord): void {
                $q->where('appointment_date', '>', $signedDate)
                    ->orWhere(function ($sameDay) use ($signedDate, $latestRecord): void {
                        $sameDay->where('appointment_date', $signedDate)
                            ->where(function ($sub) use ($latestRecord): void {
                                $sub->whereIn('status', PetshashtoTaxonomy::ACTIONABLE_APPOINTMENT_STATUSES)
                                    ->orWhere('id', '>', $latestRecord->appointment_id);
                            });
                    });
            })
            ->exists();

        if ($hasNewerNonCancelledAppt) {
            return null;
        }

        $vetUser = $latestRecord->vet;
        $vetProfile = $vetUser?->vetProfile;
        $vetAvailable = $vetProfile !== null && $vetProfile->isAcceptingBookings();
        $suggestedDate = $followUpDate->lessThan($today) ? $today->copy() : $followUpDate->copy();

        $rebookMode = null;
        $rebookUrl = null;
        if ($vetAvailable) {
            $originalMode = (string) ($latestRecord->appointment?->consult_mode ?? '');
            $offeredModes = $vetProfile->offeredModes();
            $rebookMode = in_array($originalMode, $offeredModes, true)
                ? $originalMode
                : ($offeredModes[0] ?? 'clinic');

            $rebookUrl = route('owner.book', [
                'vet' => $vetProfile->id,
                'pet_id' => $this->id,
                'visit_reason' => 'Follow-up',
                'consult_mode' => $rebookMode,
                'date' => $suggestedDate->toDateString(),
            ]);
        }

        $absDays = abs($daysDelta);
        $countdownLabel = match (true) {
            $daysDelta < 0 => 'Follow-up overdue by '.$absDays.' '.($absDays === 1 ? 'day' : 'days'),
            $daysDelta === 0 => 'Follow-up due today',
            default => 'Follow-up due in '.$daysDelta.' '.($daysDelta === 1 ? 'day' : 'days'),
        };

        return [
            'pet' => $this,
            'record' => $latestRecord,
            'vet_user' => $vetUser,
            'vet_profile' => $vetProfile,
            'follow_up_date' => $followUpDate,
            'suggested_date' => $suggestedDate,
            'days_delta' => $daysDelta,
            'is_overdue' => $daysDelta < 0,
            'countdown_label' => $countdownLabel,
            'vet_available' => $vetAvailable,
            'rebook_mode' => $rebookMode,
            'rebook_url' => $rebookUrl,
            'fallback_url' => route('home', ['species' => $this->species]).'#directory',
        ];
    }
}
