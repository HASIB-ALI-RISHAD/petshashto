<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\VetProfile;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        $district = $this->stringQuery($request, 'district');
        $thana = $this->stringQuery($request, 'thana_area');
        $species = $this->stringQuery($request, 'species');
        $mode = $this->stringQuery($request, 'mode');
        $service = $this->stringQuery($request, 'service');
        $keyword = $this->stringQuery($request, 'q');
        $sort = $this->stringQuery($request, 'sort', 'rating');
        if (! in_array($sort, PetshashtoTaxonomy::DIRECTORY_SORTS, true)) {
            $sort = 'rating';
        }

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

        $today = now();
        $todayBookedByVetWindow = [];
        if ($vets->isNotEmpty()) {
            $rows = Appointment::query()
                ->whereIn('vet_id', $vets->pluck('user_id')->all())
                ->where('appointment_date', $today->toDateString())
                ->whereIn('status', PetshashtoTaxonomy::ACTIVE_SLOT_STATUSES)
                ->selectRaw('vet_id, time_window, COUNT(*) as aggregate')
                ->groupBy(['vet_id', 'time_window'])
                ->get();

            foreach ($rows as $row) {
                $todayBookedByVetWindow[(int) $row->vet_id][(string) $row->time_window] = (int) $row->aggregate;
            }
        }

        $todaySlots = [];
        foreach ($vets as $vet) {
            if (! $vet->isWorkingOnDate($today)) {
                $todaySlots[$vet->id] = 0;

                continue;
            }

            $capacity = (int) $vet->slots_per_window;
            $remaining = 0;
            foreach ($vet->timeWindowsList() as $windowName) {
                $booked = $todayBookedByVetWindow[(int) $vet->user_id][$windowName] ?? 0;
                $remaining += max(0, $capacity - $booked);
            }
            $todaySlots[$vet->id] = $remaining;
        }

        $reviewStats = [];
        if ($vets->isNotEmpty()) {
            $reviewRows = Appointment::query()
                ->whereIn('vet_id', $vets->pluck('user_id')->all())
                ->where('status', 'completed')
                ->whereNotNull('rating')
                ->selectRaw('vet_id, AVG(rating) as avg_rating, COUNT(*) as review_count')
                ->groupBy('vet_id')
                ->get();

            foreach ($reviewRows as $row) {
                $reviewStats[(int) $row->vet_id] = [
                    'avg_rating' => round((float) $row->avg_rating, 1),
                    'review_count' => (int) $row->review_count,
                ];
            }
        }

        $vets = $vets->sort(function (VetProfile $a, VetProfile $b) use ($sort, $todaySlots, $reviewStats, $mode): int {
            $statA = $reviewStats[(int) $a->user_id] ?? ['avg_rating' => 0.0, 'review_count' => 0];
            $statB = $reviewStats[(int) $b->user_id] ?? ['avg_rating' => 0.0, 'review_count' => 0];
            $feeMode = $mode !== '' ? $mode : null;
            $feeCmp = $a->lowestOfferedFee($feeMode) <=> $b->lowestOfferedFee($feeMode);

            if ($sort === 'lowest_fee') {
                if ($feeCmp !== 0) {
                    return $feeCmp;
                }

                return ($statB['avg_rating'] <=> $statA['avg_rating'])
                    ?: ($statB['review_count'] <=> $statA['review_count'])
                    ?: ($a->id <=> $b->id);
            }

            if ($sort === 'most_reviewed') {
                return ($statB['review_count'] <=> $statA['review_count'])
                    ?: ($statB['avg_rating'] <=> $statA['avg_rating'])
                    ?: $feeCmp
                    ?: ($a->id <=> $b->id);
            }

            if ($sort === 'available_today') {
                return (($todaySlots[$b->id] ?? 0) <=> ($todaySlots[$a->id] ?? 0))
                    ?: ($statB['avg_rating'] <=> $statA['avg_rating'])
                    ?: $feeCmp
                    ?: ($a->id <=> $b->id);
            }

            // Default: 'rating' (Highest Rated: avg desc, review count desc, lowest fee asc)
            return ($statB['avg_rating'] <=> $statA['avg_rating'])
                ?: ($statB['review_count'] <=> $statA['review_count'])
                ?: $feeCmp
                ?: ($a->id <=> $b->id);
        })->values();

        $thanaOptions = $district !== '' && isset(PetshashtoTaxonomy::DISTRICTS[$district])
            ? PetshashtoTaxonomy::DISTRICTS[$district]
            : collect(PetshashtoTaxonomy::DISTRICTS)->flatten()->values()->all();

        $favoriteVetIds = $this->isAuthenticatedOwner()
            ? Auth::user()->favoriteVets()->pluck('vet_profiles.id')->map(fn ($id): int => (int) $id)->all()
            : [];

        return view('home', [
            'vets' => $vets,
            'todaySlots' => $todaySlots,
            'reviewStats' => $reviewStats,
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

        $reviews = $vet->verifiedReviewsQuery()
            ->with(['owner', 'pet'])
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->get();

        $reviewCount = $reviews->count();
        $averageRating = $reviewCount > 0 ? round((float) $reviews->avg('rating'), 1) : null;

        return view('vets.show', [
            'vet' => $vet,
            'isSaved' => $isSaved,
            'todayAvailability' => $vet->availabilityForDate(now()),
            'reviews' => $reviews,
            'reviewCount' => $reviewCount,
            'averageRating' => $averageRating,
        ]);
    }

    private function stringQuery(Request $request, string $key, string $default = ''): string
    {
        $value = $request->query($key, $default);

        return is_string($value) ? trim($value) : $default;
    }

    private function isAuthenticatedOwner(): bool
    {
        return Auth::check() && Auth::user()->role === 'owner';
    }
}
