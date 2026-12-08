<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function dashboard(): View
    {
        $ownerCount = User::where('role', 'owner')->count();
        $activePetCount = Pet::count();
        $archivedPetCount = Pet::onlyTrashed()->count();
        $speciesBreakdown = Pet::query()
            ->selectRaw('species, COUNT(*) as total')
            ->groupBy('species')
            ->pluck('total', 'species')
            ->all();

        $discoverableVetCount = VetProfile::query()->discoverable()->count();
        $totalVetCount = VetProfile::count();
        $vets = VetProfile::query()
            ->with(['user', 'acceptedSpecies', 'clinicServices'])
            ->latest()
            ->get();

        return view('admin.dashboard', [
            'ownerCount' => $ownerCount,
            'activePetCount' => $activePetCount,
            'archivedPetCount' => $archivedPetCount,
            'speciesBreakdown' => $speciesBreakdown,
            'discoverableVetCount' => $discoverableVetCount,
            'totalVetCount' => $totalVetCount,
            'vets' => $vets,
        ]);
    }
}
