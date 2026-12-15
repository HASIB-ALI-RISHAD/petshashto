<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoCodeRedemption extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'promo_code_id',
        'user_id',
        'appointment_id',
        'discount_amount',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'discount_amount' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class, 'promo_code_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }
}
