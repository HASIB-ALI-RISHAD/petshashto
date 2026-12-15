<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    /**
     * Mass assignable attributes for Pet Parents, Veterinarians, and Admins.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'district',
        'thana_area',
        'address',
        'role',
        'password',
    ];

    /**
     * Hidden attributes for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function pets(): HasMany
    {
        return $this->hasMany(Pet::class, 'owner_id');
    }

    public function vetProfile(): HasOne
    {
        return $this->hasOne(VetProfile::class, 'user_id');
    }

    public function favoriteVets(): BelongsToMany
    {
        return $this->belongsToMany(VetProfile::class, 'favorite_vets', 'user_id', 'vet_profile_id')
            ->withPivot('created_at')
            ->orderByPivot('created_at', 'desc');
    }

    public function ownerAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'owner_id');
    }

    public function vetAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'vet_id');
    }

    public function promoCodeRedemptions(): HasMany
    {
        return $this->hasMany(PromoCodeRedemption::class, 'user_id');
    }

    public function vetMedicalRecords(): HasMany
    {
        return $this->hasMany(MedicalRecord::class, 'vet_id');
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'user_id');
    }

    public function dashboardRoute(): string
    {
        return match ($this->role) {
            'admin' => 'admin.dashboard',
            'vet' => 'vet.dashboard',
            default => 'owner.dashboard',
        };
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $letters = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= strtoupper(substr($word, 0, 1));
        }

        return $letters !== '' ? $letters : 'PS';
    }
}
