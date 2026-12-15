<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_no',
        'appointment_id',
        'booking_deposit',
        'promo_code_snapshot',
        'promo_discount',
        'vet_fee',
        'online_paid_amount',
        'due_at_visit_amount',
        'payment_method',
        'payment_status',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'booking_deposit' => 'integer',
            'promo_discount' => 'integer',
            'vet_fee' => 'integer',
            'online_paid_amount' => 'integer',
            'due_at_visit_amount' => 'integer',
            'refunded_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }
}
