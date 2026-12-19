<?php

namespace App\Http\Controllers;

use App\Models\PromoCode;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminPromoCodeController extends Controller
{
    public function index(): View
    {
        $promos = PromoCode::query()
            ->withCount('redemptions')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->get();

        return view('admin.promos.index', [
            'promos' => $promos,
            'bookingDeposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rawCode = $request->input('code');
        if (is_string($rawCode)) {
            $request->merge([
                'code' => PromoCode::normalizeCode($rawCode),
            ]);
        }

        $rawDiscountType = $request->input('discount_type', 'flat');
        $discountType = is_string($rawDiscountType) ? $rawDiscountType : 'flat';
        $maxDiscountValue = $discountType === 'percent' ? 100 : PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT * 10;

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', 'unique:promo_codes,code'],
            'discount_type' => ['required', 'string', Rule::in(PetshashtoTaxonomy::PROMO_DISCOUNT_TYPES)],
            'discount_value' => ['required', 'integer', 'min:1', 'max:'.$maxDiscountValue],
            'max_discount_bdt' => ['nullable', 'integer', 'min:1', 'max:'.(PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT * 10)],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'code.regex' => 'Promo Code may contain only uppercase letters, numbers, hyphens, or underscores.',
        ]);

        try {
            PromoCode::create([
                'code' => $validated['code'],
                'discount_type' => $validated['discount_type'],
                'discount_value' => (int) $validated['discount_value'],
                'max_discount_bdt' => $validated['discount_type'] === 'percent' && isset($validated['max_discount_bdt']) && $validated['max_discount_bdt'] !== ''
                    ? (int) $validated['max_discount_bdt']
                    : null,
                'max_uses' => isset($validated['max_uses']) && $validated['max_uses'] !== '' ? (int) $validated['max_uses'] : null,
                'expires_at' => $validated['expires_at'] ?? null,
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'code' => 'The code has already been taken.',
            ]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' || (($e->errorInfo[0] ?? null) === '23000')) {
                throw ValidationException::withMessages([
                    'code' => 'The code has already been taken.',
                ]);
            }

            throw $e;
        }

        return redirect()
            ->route('admin.promos.index')
            ->with('success', "Promo Code {$validated['code']} created and activated.");
    }

    public function toggle(PromoCode $promo): RedirectResponse
    {
        $promo->update([
            'is_active' => ! $promo->is_active,
        ]);

        $stateLabel = $promo->is_active ? 'activated' : 'deactivated';

        return redirect()
            ->route('admin.promos.index')
            ->with('success', "Promo Code {$promo->code} {$stateLabel}.");
    }

    public function destroy(PromoCode $promo): RedirectResponse
    {
        $code = $promo->code;

        $deleted = DB::transaction(function () use ($promo): bool {
            $lockedPromo = PromoCode::query()->whereKey($promo->id)->lockForUpdate()->firstOrFail();
            if ($lockedPromo->redemptions()->exists()) {
                return false;
            }

            $lockedPromo->delete();

            return true;
        });

        if (! $deleted) {
            return redirect()
                ->route('admin.promos.index')
                ->with('error', "Promo Code {$code} has existing redemptions and cannot be deleted. Deactivate it instead.");
        }

        return redirect()
            ->route('admin.promos.index')
            ->with('success', "Unused Promo Code {$code} was permanently deleted.");
    }
}
