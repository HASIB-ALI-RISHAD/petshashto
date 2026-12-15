<?php

namespace App\Http\Controllers;

use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VetListingController extends Controller
{
    public function show(): View
    {
        $vet = Auth::user()?->vetProfile;
        abort_if(! $vet, 404, 'Veterinarian profile not found.');

        $payments = $vet->listingPayments()->with('grantedByAdmin')->get();
        $nextWindow = $vet->nextListingCycleWindow();

        return view('vet.listing', [
            'user' => Auth::user(),
            'vet' => $vet,
            'payments' => $payments,
            'paymentMethods' => PetshashtoTaxonomy::PAYMENT_METHODS,
            'monthlyFee' => PetshashtoTaxonomy::LISTING_PLAN_MONTHLY_FEE_BDT,
            'cycleDays' => PetshashtoTaxonomy::LISTING_PLAN_CYCLE_DAYS,
            'nextStartsAt' => $nextWindow['starts_at'],
            'nextEndsAt' => $nextWindow['ends_at'],
        ]);
    }

    public function renew(Request $request): RedirectResponse
    {
        $vet = Auth::user()?->vetProfile;
        abort_if(! $vet, 404, 'Veterinarian profile not found.');

        $validated = $request->validate([
            'payment_method' => ['required', 'string', Rule::in(PetshashtoTaxonomy::PAYMENT_METHODS)],
        ]);

        $payment = $vet->renewListingPlan($validated['payment_method']);

        return redirect()
            ->route('vet.listing')
            ->with(
                'success',
                'Listing Plan renewed via '.$payment->payment_method.' (৳'.number_format($payment->amount_bdt).'). Active through '.$payment->period_ends_at->format('M d, Y').'.'
            );
    }
}
