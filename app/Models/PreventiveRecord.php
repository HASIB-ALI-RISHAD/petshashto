<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreventiveRecord extends Model
{
    protected $fillable = [
        'pet_id',
        'vet_id',
        'item_name',
        'care_type',
        'administered_date',
        'next_due_date',
        'batch_no',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'administered_date' => 'date',
            'next_due_date' => 'date',
        ];
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class, 'pet_id');
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function isVetLogged(): bool
    {
        return $this->vet_id !== null;
    }

    public function loggedByLabel(): string
    {
        if (! $this->isVetLogged()) {
            return 'Self-logged';
        }

        $name = trim((string) $this->vet?->name);
        if ($name === '') {
            return 'Logged by Veterinarian';
        }

        return preg_match('/^Dr\.?\s/i', $name) === 1
            ? 'Logged by '.$name
            : 'Logged by Dr. '.$name;
    }

    public function daysUntilDue(): int
    {
        $today = now()->startOfDay();
        $due = $this->next_due_date->copy()->startOfDay();

        return (int) round($today->diffInDays($due, false));
    }

    public function isOverdue(): bool
    {
        return $this->next_due_date !== null && $this->daysUntilDue() < 0;
    }

    public function isDueSoon(): bool
    {
        return $this->next_due_date !== null
            && ! $this->isOverdue()
            && $this->daysUntilDue() <= PetshashtoTaxonomy::PREVENTIVE_DUE_SOON_DAYS;
    }

    public function countdownLabel(): string
    {
        $days = $this->daysUntilDue();

        if ($days < 0) {
            $overdueDays = abs($days);

            return 'Overdue by '.$overdueDays.' '.($overdueDays === 1 ? 'day' : 'days');
        }

        if ($days === 0) {
            return 'Due today';
        }

        if ($days <= PetshashtoTaxonomy::PREVENTIVE_DUE_SOON_DAYS) {
            return 'Due in '.$days.' '.($days === 1 ? 'day' : 'days');
        }

        return 'Up to date';
    }

    public function countdownBadgeClass(): string
    {
        if ($this->isOverdue()) {
            return 'ps-tag-crimson';
        }

        if ($this->isDueSoon()) {
            return 'ps-tag-ochre';
        }

        return 'ps-tag-pine';
    }
}
