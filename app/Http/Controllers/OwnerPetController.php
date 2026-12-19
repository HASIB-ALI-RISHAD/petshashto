<?php

namespace App\Http\Controllers;

use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OwnerPetController extends Controller
{
    public function dashboard(): View
    {
        $user = Auth::user();
        $pets = $user->pets()
            ->with([
                'medicalRecords.vet.vetProfile',
                'medicalRecords.appointment',
            ])
            ->latest()
            ->get();
        $archivedPets = $user->pets()->onlyTrashed()->latest('deleted_at')->get();
        $savedVets = $user->favoriteVets()->with(['user', 'acceptedSpecies'])->get();

        $followUpReminders = $pets
            ->map(fn (Pet $pet): ?array => $pet->activeFollowUpReminder())
            ->filter()
            ->values();

        $activeCarePlans = MedicalRecord::query()
            ->whereIn('pet_id', $pets->pluck('id'))
            ->whereHas('carePlanTasks')
            ->with(['pet', 'vet.vetProfile', 'carePlanTasks.checkoffs'])
            ->orderByDesc('vet_signed_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (MedicalRecord $record): bool => $record->isCarePlanRunningToday())
            ->values();

        return view('owner.dashboard', [
            'user' => $user,
            'pets' => $pets,
            'archivedPets' => $archivedPets,
            'savedVets' => $savedVets,
            'followUpReminders' => $followUpReminders,
            'activeCarePlans' => $activeCarePlans,
        ]);
    }

    public function index(): View
    {
        $user = Auth::user();
        $pets = $user->pets()->latest()->get();
        $archivedPets = $user->pets()->onlyTrashed()->latest('deleted_at')->get();

        return view('owner.pets.index', [
            'pets' => $pets,
            'archivedPets' => $archivedPets,
            'speciesList' => PetshashtoTaxonomy::SPECIES,
            'genders' => PetshashtoTaxonomy::GENDERS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePet($request);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('pets', 'public');
        }

        $pet = Pet::create([
            'owner_id' => Auth::id(),
            'name' => $validated['name'],
            'species' => $validated['species'],
            'breed' => $validated['breed'],
            'dob' => $validated['dob'] ?? null,
            'age_months' => (int) $validated['age_months'],
            'gender' => $validated['gender'],
            'weight_kg' => $validated['weight_kg'],
            'allergies' => $this->nullableTrimmed($validated['allergies'] ?? null),
            'neutered' => $request->boolean('neutered'),
            'microchip_no' => $this->nullableTrimmed($validated['microchip_no'] ?? null),
            'photo_path' => $photoPath,
        ]);

        return redirect()
            ->route('owner.pets.show', $pet)
            ->with('success', "{$pet->name}'s Pet Passport has been created.");
    }

    public function show(Request $request, Pet $pet): View
    {
        abort_unless((int) $pet->owner_id === (int) Auth::id(), 403);

        $pet->load([
            'preventiveRecords.vet',
            'medicalRecords.vet.vetProfile',
            'medicalRecords.appointment',
        ]);

        $preventiveRecords = $pet->preventiveRecords;
        $overdueRecords = $preventiveRecords
            ->filter(fn ($record): bool => $record->isOverdue())
            ->sortBy('next_due_date')
            ->values();
        $dueSoonRecords = $preventiveRecords
            ->filter(fn ($record): bool => $record->isDueSoon())
            ->sortBy('next_due_date')
            ->values();

        $rawTimeline = $request->query('timeline');
        $timelineFilter = Pet::normalizeTimelineFilter(is_string($rawTimeline) ? $rawTimeline : null);
        $timelineEntries = $pet->unifiedMedicalTimeline($timelineFilter);

        return view('owner.pets.show', [
            'pet' => $pet,
            'speciesList' => PetshashtoTaxonomy::SPECIES,
            'genders' => PetshashtoTaxonomy::GENDERS,
            'careTypes' => PetshashtoTaxonomy::PREVENTIVE_CARE_TYPES,
            'preventiveRecords' => $preventiveRecords,
            'overdueRecords' => $overdueRecords,
            'dueSoonRecords' => $dueSoonRecords,
            'timelineEntries' => $timelineEntries,
            'timelineFilter' => $timelineFilter,
            'weightPoints' => $pet->weightTrendPoints(),
            'followUpReminder' => $pet->activeFollowUpReminder(),
        ]);
    }

    public function update(Request $request, Pet $pet): RedirectResponse
    {
        abort_unless((int) $pet->owner_id === (int) Auth::id(), 403);

        $validated = $this->validatePet($request);
        $photoPath = $pet->photo_path;

        if ($request->boolean('remove_photo') && $photoPath) {
            Storage::disk('public')->delete($photoPath);
            $photoPath = null;
        }

        if ($request->hasFile('photo')) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            $photoPath = $request->file('photo')->store('pets', 'public');
        }

        $pet->update([
            'name' => $validated['name'],
            'species' => $validated['species'],
            'breed' => $validated['breed'],
            'dob' => $validated['dob'] ?? null,
            'age_months' => (int) $validated['age_months'],
            'gender' => $validated['gender'],
            'weight_kg' => $validated['weight_kg'],
            'allergies' => $this->nullableTrimmed($validated['allergies'] ?? null),
            'neutered' => $request->boolean('neutered'),
            'microchip_no' => $this->nullableTrimmed($validated['microchip_no'] ?? null),
            'photo_path' => $photoPath,
        ]);

        return redirect()
            ->route('owner.pets.show', $pet)
            ->with('success', "{$pet->name}'s Pet Passport was updated.");
    }

    public function destroy(Request $request, Pet $pet): RedirectResponse
    {
        abort_unless((int) $pet->owner_id === (int) Auth::id(), 403);

        $petName = $pet->name;

        if ($request->boolean('archive') || $pet->hasClinicalOrBillingHistory()) {
            $pet->delete();

            return redirect()
                ->route('owner.pets.index')
                ->with('success', "{$petName} was archived to preserve historical records. You can restore anytime from Archived Pets.");
        }

        if ($pet->photo_path) {
            Storage::disk('public')->delete($pet->photo_path);
        }

        $pet->forceDelete();

        return redirect()
            ->route('owner.pets.index')
            ->with('success', "{$petName} was permanently deleted.");
    }

    public function restore(int|string $pet): RedirectResponse
    {
        abort_unless(ctype_digit((string) $pet), 404);

        $archivedPet = Pet::onlyTrashed()->findOrFail((int) $pet);
        abort_unless((int) $archivedPet->owner_id === (int) Auth::id(), 403);

        $archivedPet->restore();

        return redirect()
            ->route('owner.pets.index')
            ->with('success', "{$archivedPet->name} has been restored to your active Pet Passports.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePet(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'species' => ['required', 'string', Rule::in(PetshashtoTaxonomy::SPECIES)],
            'breed' => ['required', 'string', 'max:80'],
            'dob' => ['nullable', 'date', 'before_or_equal:today'],
            'age_months' => ['required', 'integer', 'min:0', 'max:360'],
            'gender' => ['required', 'string', Rule::in(PetshashtoTaxonomy::GENDERS)],
            'weight_kg' => ['required', 'numeric', 'min:0.05', 'max:150'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'neutered' => ['nullable', 'boolean'],
            'microchip_no' => ['nullable', 'string', 'max:60'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ]);
    }

    private function nullableTrimmed(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
