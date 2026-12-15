<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Appointment extends Model
{
    protected $fillable = [
        'booking_code',
        'pet_id',
        'owner_id',
        'vet_id',
        'consult_mode',
        'visit_reason',
        'appointment_date',
        'time_window',
        'symptoms',
        'triage_level',
        'ai_triage_json',
        'online_meeting_link',
        'status',
        'cancellation_reason',
        'cancelled_by_role',
        'rating',
        'review_text',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'appointment_date' => 'date',
            'ai_triage_json' => 'array',
            'rating' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Store clean YYYY-MM-DD strings across MariaDB and SQLite so composite slot indexes match directly.
     */
    protected function appointmentDate(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class, 'pet_id')->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'appointment_id');
    }

    public function promoCodeRedemption(): HasOne
    {
        return $this->hasOne(PromoCodeRedemption::class, 'appointment_id');
    }

    public function medicalRecord(): HasOne
    {
        return $this->hasOne(MedicalRecord::class, 'appointment_id');
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'appointment_id');
    }

    public function consultModeLabel(): string
    {
        return match ($this->consult_mode) {
            'online' => 'Online Tele-Vet',
            'home' => 'Home Visit',
            default => 'In-Clinic',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            'no_show' => 'No-Show',
            default => 'Confirmed',
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'completed' => 'ps-tag-pine',
            'in_progress' => 'ps-tag-ochre',
            'cancelled', 'no_show' => 'ps-tag-crimson',
            default => 'ps-tag-pine',
        };
    }

    public function triageBadgeClass(): string
    {
        return match ($this->triage_level) {
            'CRITICAL' => 'ps-tag-crimson',
            'URGENT' => 'ps-tag-ochre',
            default => 'ps-tag-sand',
        };
    }

    public function triagePriorityRank(): int
    {
        return match ($this->triage_level) {
            'CRITICAL' => 1,
            'URGENT' => 2,
            default => 3,
        };
    }

    public function isActionable(): bool
    {
        return in_array($this->status, PetshashtoTaxonomy::ACTIONABLE_APPOINTMENT_STATUSES, true);
    }

    public function canMarkNoShow(?Carbon $asOf = null): bool
    {
        if (! $this->isActionable() || ! $this->appointment_date) {
            return false;
        }

        $today = ($asOf ?? now())->copy()->startOfDay();

        return $this->appointment_date->copy()->startOfDay()->lessThanOrEqualTo($today);
    }

    /**
     * Cancel Appointment, mark split Invoice refunded, and restore any Promo Code eligibility.
     */
    public function cancelAndRefund(string $cancelledByRole, string $reason): void
    {
        $this->update([
            'status' => 'cancelled',
            'cancelled_by_role' => $cancelledByRole,
            'cancellation_reason' => trim($reason),
        ]);

        if ($this->invoice) {
            $this->invoice->update([
                'payment_status' => 'refunded',
                'refunded_at' => now(),
            ]);
        }

        $this->promoCodeRedemption()->delete();
    }

    public function hasReview(): bool
    {
        return $this->rating !== null;
    }

    public function canBeReviewed(): bool
    {
        return $this->status === 'completed' && ! $this->hasReview();
    }
}
