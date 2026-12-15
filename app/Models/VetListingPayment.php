<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VetListingPayment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'vet_profile_id',
        'entry_type',
        'amount_bdt',
        'days_added',
        'payment_method',
        'period_starts_at',
        'period_ends_at',
        'granted_by_admin_id',
        'note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_bdt' => 'integer',
            'days_added' => 'integer',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function vetProfile(): BelongsTo
    {
        return $this->belongsTo(VetProfile::class, 'vet_profile_id');
    }

    public function grantedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_admin_id');
    }
}
