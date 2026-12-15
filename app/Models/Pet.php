<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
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
}
