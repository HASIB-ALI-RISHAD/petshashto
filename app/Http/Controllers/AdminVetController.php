<?php

namespace App\Http\Controllers;

use App\Models\VetListingPayment;
use App\Models\VetProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminVetController extends Controller
{
    public function index(): View
    {
        $vets = VetProfile::query()
            ->with(['user', 'acceptedSpecies', 'clinicServices'])
            ->withCount('listingPayments')
            ->orderByDesc('id')
            ->get();

        $recentPayments = VetListingPayment::query()
            ->with(['vetProfile.user', 'grantedByAdmin'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('admin.vets.index', [
            'vets' => $vets,
            'recentPayments' => $recentPayments,
        ]);
    }

    public function toggleSuspend(VetProfile $vet): RedirectResponse
    {
        $vet->loadMissing('user');
        $vet->is_suspended = ! $vet->is_suspended;
        $vet->save();

        $state = $vet->is_suspended ? 'suspended and hidden from public discovery' : 'restored to active status';

        return redirect()
            ->route('admin.vets.index')
            ->with('success', "{$vet->user->name} ({$vet->clinic_name}) was {$state}.");
    }

    public function grantListing(Request $request, VetProfile $vet): RedirectResponse
    {
        $vet->loadMissing('user');

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $payment = $vet->grantListingPlanByAdmin((int) Auth::id(), $validated['note'] ?? null);

        return redirect()
            ->route('admin.vets.index')
            ->with(
                'success',
                "Granted +{$payment->days_added} days (৳0 Admin Grant) to {$vet->user->name}; coverage now valid until {$vet->listing_expires_at->format('M d, Y')}."
            );
    }
}
