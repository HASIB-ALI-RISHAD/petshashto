<?php

namespace App\Http\Controllers;

use App\Models\VetProfile;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        $district = trim((string) $request->query('district', ''));
        $thana = trim((string) $request->query('thana_area', ''));
        $species = trim((string) $request->query('species', ''));
        $mode = trim((string) $request->query('mode', ''));
        $service = trim((string) $request->query('service', ''));
        $keyword = trim((string) $request->query('q', ''));
        $sort = trim((string) $request->query('sort', 'lowest_fee'));

        $query = VetProfile::query()
            ->with(['user', 'acceptedSpecies', 'clinicServices'])
            ->discoverable();

        if ($district !== '') {
            $query->where('district', $district);
        }

        if ($thana !== '') {
            $query->where('thana_area', $thana);
        }

        if ($species !== '' && in_array($species, PetshashtoTaxonomy::SPECIES, true)) {
            $query->whereHas('acceptedSpecies', fn ($q) => $q->where('species', $species));
        }

        if ($mode === 'clinic') {
            $query->where('offers_clinic', true);
        } elseif ($mode === 'online') {
            $query->where('offers_online', true);
        } elseif ($mode === 'home') {
            $query->where('offers_home_visit', true);
        }

        if ($service !== '' && in_array($service, PetshashtoTaxonomy::CLINIC_SERVICES, true)) {
            $query->whereHas('clinicServices', fn ($q) => $q->where('service', $service));
        }

        if ($keyword !== '') {
            $like = '%'.$keyword.'%';
            $query->where(function ($sub) use ($like): void {
                $sub->where('clinic_name', 'like', $like)
                    ->orWhere('specialty', 'like', $like)
                    ->orWhere('thana_area', 'like', $like)
                    ->orWhere('district', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
            });
        }

        $vets = $query->get();

        if ($sort === 'newest') {
            $vets = $vets->sortByDesc('id')->values();
        } else {
            $vets = $vets->sortBy(fn (VetProfile $vet): int => $vet->lowestOfferedFee($mode !== '' ? $mode : null))->values();
        }

        $thanaOptions = $district !== '' && isset(PetshashtoTaxonomy::DISTRICTS[$district])
            ? PetshashtoTaxonomy::DISTRICTS[$district]
            : collect(PetshashtoTaxonomy::DISTRICTS)->flatten()->values()->all();

        $favoriteVetIds = $this->isAuthenticatedOwner()
            ? Auth::user()->favoriteVets()->pluck('vet_profiles.id')->map(fn ($id): int => (int) $id)->all()
            : [];

        return view('home', [
            'vets' => $vets,
            'activeVetCount' => VetProfile::query()->discoverable()->count(),
            'favoriteVetIds' => $favoriteVetIds,
            'districts' => PetshashtoTaxonomy::DISTRICTS,
            'thanaOptions' => $thanaOptions,
            'speciesList' => PetshashtoTaxonomy::SPECIES,
            'servicesList' => PetshashtoTaxonomy::CLINIC_SERVICES,
            'filters' => [
                'district' => $district,
                'thana_area' => $thana,
                'species' => $species,
                'mode' => $mode,
                'service' => $service,
                'q' => $keyword,
                'sort' => $sort,
            ],
        ]);
    }

    public function showVet(VetProfile $vet): View
    {
        $vet->load(['user', 'acceptedSpecies', 'clinicServices']);
        $isSaved = $this->isAuthenticatedOwner()
            ? Auth::user()->favoriteVets()->where('vet_profiles.id', $vet->id)->exists()
            : false;

        return view('vets.show', [
            'vet' => $vet,
            'isSaved' => $isSaved,
        ]);
    }

    private function isAuthenticatedOwner(): bool
    {
        return Auth::check() && Auth::user()->role === 'owner';
    }
}
