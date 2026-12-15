<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\PromoCode;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\VetListingPayment;
use App\Models\VetProfile;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function dashboard(): View
    {
        // KPI 1: Net Deposits Collected (paid non-refunded invoices: booking_deposit - promo_discount)
        $netDepositsCollected = (int) Invoice::query()
            ->where('payment_status', 'paid')
            ->selectRaw('COALESCE(SUM(booking_deposit - promo_discount), 0) as total')
            ->value('total');
        $paidInvoiceCount = Invoice::query()->where('payment_status', 'paid')->count();
        $refundedInvoiceCount = Invoice::query()->where('payment_status', 'refunded')->count();

        // KPI 2: Monthly Listing Revenue (paid renewals only; ৳0 Admin grants never inflate revenue)
        $monthlyListingRevenue = (int) VetListingPayment::query()
            ->where('entry_type', 'renewal')
            ->sum('amount_bdt');
        $paidRenewalCount = VetListingPayment::query()->where('entry_type', 'renewal')->count();
        $adminGrantCount = VetListingPayment::query()->where('entry_type', 'admin_grant')->count();

        // KPI 3: Active Pet Parents, Active Pets (with species breakdown), & Discoverable/Total Vets
        $ownerCount = User::query()->where('role', 'owner')->count();
        $activePetCount = Pet::query()->count();
        $archivedPetCount = Pet::onlyTrashed()->count();
        $speciesBreakdown = Pet::query()
            ->selectRaw('species, COUNT(*) as total')
            ->groupBy('species')
            ->pluck('total', 'species')
            ->all();

        $discoverableVetCount = VetProfile::query()->discoverable()->count();
        $totalVetCount = VetProfile::query()->count();
        $suspendedVetCount = VetProfile::query()->where('is_suspended', true)->count();
        $expiredVetCount = VetProfile::query()
            ->where('is_suspended', false)
            ->where('listing_expires_at', '<=', now())
            ->count();

        // KPI 4: Appointment Completion Rate across resolved Appointments (completed / (completed + cancelled + no_show))
        $statusCounts = Appointment::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count): int => (int) $count)
            ->all();

        $completedCount = $statusCounts['completed'] ?? 0;
        $cancelledCount = $statusCounts['cancelled'] ?? 0;
        $noShowCount = $statusCounts['no_show'] ?? 0;
        $activeAppointmentsCount = ($statusCounts['confirmed'] ?? 0) + ($statusCounts['in_progress'] ?? 0);
        $resolvedAppointments = $completedCount + $cancelledCount + $noShowCount;
        $completionRate = $resolvedAppointments > 0
            ? round(($completedCount / $resolvedAppointments) * 100, 1)
            : 0.0;

        // Operational queues snapshot
        $openTicketCount = SupportTicket::query()->whereIn('status', ['open', 'in_progress'])->count();
        $activePromoCount = PromoCode::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()->toDateString()))
            ->count();

        $vets = VetProfile::query()
            ->with(['user', 'acceptedSpecies', 'clinicServices'])
            ->latest()
            ->get();

        return view('admin.dashboard', [
            'netDepositsCollected' => $netDepositsCollected,
            'paidInvoiceCount' => $paidInvoiceCount,
            'refundedInvoiceCount' => $refundedInvoiceCount,
            'monthlyListingRevenue' => $monthlyListingRevenue,
            'paidRenewalCount' => $paidRenewalCount,
            'adminGrantCount' => $adminGrantCount,
            'ownerCount' => $ownerCount,
            'activePetCount' => $activePetCount,
            'archivedPetCount' => $archivedPetCount,
            'speciesBreakdown' => $speciesBreakdown,
            'discoverableVetCount' => $discoverableVetCount,
            'totalVetCount' => $totalVetCount,
            'suspendedVetCount' => $suspendedVetCount,
            'expiredVetCount' => $expiredVetCount,
            'completedCount' => $completedCount,
            'cancelledCount' => $cancelledCount,
            'noShowCount' => $noShowCount,
            'activeAppointmentsCount' => $activeAppointmentsCount,
            'resolvedAppointments' => $resolvedAppointments,
            'completionRate' => $completionRate,
            'openTicketCount' => $openTicketCount,
            'activePromoCount' => $activePromoCount,
            'vets' => $vets,
        ]);
    }
}
