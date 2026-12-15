<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_no',
        'appointment_id',
        'booking_deposit',
        'promo_code_id',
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

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class, 'promo_code_id');
    }

    /**
     * Compute Booking Deposit split across Online Paid and Due at Visit amounts.
     *
     * @return array{deposit_after_discount: int, online_paid_amount: int, due_at_visit_amount: int}
     */
    public static function calculateFeeSplit(
        string $consultMode,
        int $vetFee,
        int $promoDiscount = 0,
        int $deposit = PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
    ): array {
        $depositAfterDiscount = max(0, $deposit - $promoDiscount);

        return [
            'deposit_after_discount' => $depositAfterDiscount,
            'online_paid_amount' => $consultMode === 'online' ? $depositAfterDiscount + $vetFee : $depositAfterDiscount,
            'due_at_visit_amount' => $consultMode === 'online' ? 0 : $vetFee,
        ];
    }

    public function formattedOnlinePaidAmount(): string
    {
        if ($this->online_paid_amount === 0 && $this->payment_method === PetshashtoTaxonomy::PROMO_WAIVED_PAYMENT_METHOD) {
            return '৳0 — Promo Waived';
        }

        return '৳'.number_format($this->online_paid_amount);
    }
}
