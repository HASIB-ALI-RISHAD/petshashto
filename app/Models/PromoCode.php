<?php

namespace App\Models;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PromoCode extends Model
{
    protected $fillable = [
        'code',
        'discount_type',
        'discount_value',
        'max_discount_bdt',
        'max_uses',
        'expires_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'max_discount_bdt' => 'integer',
            'max_uses' => 'integer',
            'expires_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public static function normalizeCode(string $raw): string
    {
        return strtoupper(trim($raw));
    }

    protected function code(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => self::normalizeCode((string) $value),
        );
    }

    /**
     * Store clean YYYY-MM-DD strings across MariaDB and SQLite for consistent date comparisons.
     */
    protected function expiresAt(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => ($value !== null && $value !== '') ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(PromoCodeRedemption::class, 'promo_code_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'promo_code_id');
    }

    public function isExpired(?Carbon $asOf = null): bool
    {
        if (! $this->expires_at) {
            return false;
        }

        $today = ($asOf ?? now())->copy()->startOfDay();

        return $this->expires_at->copy()->startOfDay()->lt($today);
    }

    /**
     * Promo Codes discount strictly the Booking Deposit (never the Veterinarian's fee).
     */
    public function calculateDepositDiscount(int $deposit = PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT): int
    {
        if ($deposit <= 0) {
            return 0;
        }

        $rawDiscount = $this->discount_type === 'percent'
            ? (int) floor(($deposit * $this->discount_value) / 100)
            : (int) $this->discount_value;

        if ($this->discount_type === 'percent' && $this->max_discount_bdt !== null) {
            $rawDiscount = min($rawDiscount, (int) $this->max_discount_bdt);
        }

        return max(0, min($deposit, $rawDiscount));
    }

    public function rejectionReasonForUser(int $userId, ?int $redemptionCount = null): ?string
    {
        if (! $this->is_active) {
            return "Promo Code {$this->code} is currently inactive.";
        }

        if ($this->isExpired()) {
            return "Promo Code {$this->code} expired on {$this->expires_at->format('M d, Y')}.";
        }

        $usedCount = $redemptionCount ?? $this->redemptions()->count();
        if ($this->max_uses !== null && $usedCount >= (int) $this->max_uses) {
            return "Promo Code {$this->code} has reached its global redemption limit.";
        }

        if ($this->redemptions()->where('user_id', $userId)->exists()) {
            return "You have already redeemed Promo Code {$this->code}. Limit is 1 redemption per Pet Parent.";
        }

        return null;
    }

    public function discountSummaryLabel(): string
    {
        if ($this->discount_type === 'percent') {
            $capNote = $this->max_discount_bdt !== null ? ' (max ৳'.number_format($this->max_discount_bdt).')' : '';

            return $this->discount_value.'% off Deposit'.$capNote;
        }

        return '৳'.number_format($this->discount_value).' off Deposit';
    }

    public function statusLabel(?int $redemptionsCount = null): string
    {
        $used = $redemptionsCount ?? (int) ($this->redemptions_count ?? $this->redemptions()->count());

        if (! $this->is_active) {
            return 'Inactive';
        }
        if ($this->isExpired()) {
            return 'Expired';
        }
        if ($this->max_uses !== null && $used >= (int) $this->max_uses) {
            return 'Limit Reached';
        }

        return 'Active';
    }

    public function statusBadgeClass(?int $redemptionsCount = null): string
    {
        return match ($this->statusLabel($redemptionsCount)) {
            'Active' => 'ps-tag-pine',
            'Inactive' => 'ps-tag-sand',
            default => 'ps-tag-crimson',
        };
    }
}
