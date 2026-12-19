<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\VetProfile;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class VetProfileController extends Controller
{
    public function dashboard(): View
    {
        $vetProfile = $this->currentVetProfile();
        $user = Auth::user();
        $today = now()->toDateString();

        $todayBookedSlots = Appointment::query()
            ->where('vet_id', $user->id)
            ->where('appointment_date', $today)
            ->whereIn('status', PetshashtoTaxonomy::ACTIVE_SLOT_STATUSES)
            ->count();

        $completedConsultationsCount = Appointment::query()
            ->where('vet_id', $user->id)
            ->where('status', 'completed')
            ->count();

        // 0% platform commission: count non-refunded vet fees on completed consultations
        $grossConsultationFees = (int) Invoice::query()
            ->where('payment_status', 'paid')
            ->whereHas('appointment', fn ($q) => $q
                ->where('vet_id', $user->id)
                ->where('status', 'completed')
            )
            ->sum('vet_fee');

        $activeQueue = Appointment::query()
            ->where('vet_id', $user->id)
            ->whereIn('status', PetshashtoTaxonomy::ACTIONABLE_APPOINTMENT_STATUSES)
            ->with(['pet', 'owner', 'invoice'])
            ->get()
            ->sortBy([
                fn (Appointment $a, Appointment $b): int => $a->triagePriorityRank() <=> $b->triagePriorityRank(),
                fn (Appointment $a, Appointment $b): int => strcmp($a->appointment_date->toDateString(), $b->appointment_date->toDateString()),
                fn (Appointment $a, Appointment $b): int => $a->id <=> $b->id,
            ])
            ->values();

        $pastAppointments = Appointment::query()
            ->where('vet_id', $user->id)
            ->whereIn('status', ['completed', 'cancelled', 'no_show'])
            ->with(['pet', 'owner', 'invoice'])
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('vet.dashboard', [
            'user' => $user,
            'vet' => $vetProfile,
            'todayBookedSlots' => $todayBookedSlots,
            'completedConsultationsCount' => $completedConsultationsCount,
            'grossConsultationFees' => $grossConsultationFees,
            'activeQueue' => $activeQueue,
            'pastAppointments' => $pastAppointments,
        ]);
    }

    public function editSettings(): View
    {
        $vetProfile = $this->currentVetProfile();

        return view('vet.settings', [
            'user' => Auth::user(),
            'vet' => $vetProfile,
            'districts' => PetshashtoTaxonomy::DISTRICTS,
            'speciesList' => PetshashtoTaxonomy::SPECIES,
            'servicesList' => PetshashtoTaxonomy::CLINIC_SERVICES,
            'workingDays' => PetshashtoTaxonomy::WORKING_DAYS,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $vetProfile = $this->currentVetProfile();

        $districtInput = $request->input('district');
        $validThanas = is_string($districtInput) ? (PetshashtoTaxonomy::DISTRICTS[$districtInput] ?? []) : [];

        $validated = $request->validate([
            'degree' => ['required', 'string', 'max:100'],
            'specialty' => ['required', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:1200'],
            'clinic_name' => ['required', 'string', 'max:150'],
            'district' => ['required', 'string', Rule::in(array_keys(PetshashtoTaxonomy::DISTRICTS))],
            'thana_area' => ['required', 'string', 'max:80', Rule::in($validThanas)],
            'clinic_address' => ['required', 'string', 'max:255'],
            'offers_clinic' => ['nullable', 'boolean'],
            'clinic_fee' => ['required', 'integer', 'min:0', 'max:50000'],
            'offers_online' => ['nullable', 'boolean'],
            'online_fee' => ['required', 'integer', 'min:0', 'max:50000'],
            'offers_home_visit' => ['nullable', 'boolean'],
            'home_visit_fee' => ['required', 'integer', 'min:0', 'max:50000'],
            'accepted_species' => ['required', 'array', 'min:1'],
            'accepted_species.*' => ['required', 'string', Rule::in(PetshashtoTaxonomy::SPECIES)],
            'clinic_services' => ['nullable', 'array'],
            'clinic_services.*' => ['required', 'string', Rule::in(PetshashtoTaxonomy::CLINIC_SERVICES)],
            'available_days' => ['required', 'array', 'min:1'],
            'available_days.*' => ['required', 'string', Rule::in(PetshashtoTaxonomy::WORKING_DAYS)],
            'available_windows' => ['required', 'array', 'min:1'],
            'available_windows.*' => ['required', 'string', 'max:60'],
            'slots_per_window' => ['required', 'integer', 'min:1', 'max:15'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ]);

        $offersClinic = $request->boolean('offers_clinic');
        $offersOnline = $request->boolean('offers_online');
        $offersHomeVisit = $request->boolean('offers_home_visit');

        if (! $offersClinic && ! $offersOnline && ! $offersHomeVisit) {
            return back()
                ->withInput()
                ->withErrors(['offers_clinic' => 'Please enable at least one Care Mode (In-Clinic, Tele-Vet, or Home Visit).']);
        }

        $cleanWindows = array_values(array_unique(array_filter(array_map(
            fn ($w) => trim((string) $w),
            $validated['available_windows']
        ))));

        if ($cleanWindows === []) {
            return back()
                ->withInput()
                ->withErrors(['available_windows' => 'Please keep at least one Time Window configured.']);
        }

        $cleanDays = array_values(array_intersect(
            PetshashtoTaxonomy::WORKING_DAYS,
            array_unique($validated['available_days'])
        ));

        $oldPhotoPath = $vetProfile->photo_path;
        $newPhotoPath = null;
        $photoPath = $oldPhotoPath;
        $deleteOldPhoto = false;

        if ($request->boolean('remove_photo') && $oldPhotoPath) {
            $photoPath = null;
            $deleteOldPhoto = true;
        }
        if ($request->hasFile('photo')) {
            $newPhotoPath = $request->file('photo')->store('vets', 'public');
            $photoPath = $newPhotoPath;
            if ($oldPhotoPath) {
                $deleteOldPhoto = true;
            }
        }

        try {
            DB::transaction(function () use (
                $vetProfile,
                $validated,
                $offersClinic,
                $offersOnline,
                $offersHomeVisit,
                $cleanDays,
                $cleanWindows,
                $photoPath
            ): void {
                $vetProfile->update([
                    'photo_path' => $photoPath,
                    'degree' => $validated['degree'],
                    'specialty' => $validated['specialty'],
                    'bio' => trim((string) ($validated['bio'] ?? '')) ?: null,
                    'clinic_name' => $validated['clinic_name'],
                    'district' => $validated['district'],
                    'thana_area' => $validated['thana_area'],
                    'clinic_address' => $validated['clinic_address'],
                    'offers_clinic' => $offersClinic,
                    'clinic_fee' => (int) $validated['clinic_fee'],
                    'offers_online' => $offersOnline,
                    'online_fee' => (int) $validated['online_fee'],
                    'offers_home_visit' => $offersHomeVisit,
                    'home_visit_fee' => (int) $validated['home_visit_fee'],
                    'available_days' => implode(',', $cleanDays),
                    'available_windows' => $cleanWindows,
                    'slots_per_window' => (int) $validated['slots_per_window'],
                ]);

                $vetProfile->syncAcceptedSpecies($validated['accepted_species']);
                $vetProfile->syncClinicServices($validated['clinic_services'] ?? []);
            });
        } catch (Throwable $e) {
            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }
            throw $e;
        }

        if ($deleteOldPhoto && $oldPhotoPath && $oldPhotoPath !== $photoPath) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        return redirect()
            ->route('vet.settings')
            ->with('success', 'Clinic & Schedule settings saved.');
    }

    private function currentVetProfile(): VetProfile
    {
        $vetProfile = Auth::user()?->vetProfile;
        abort_if(! $vetProfile, 404, 'Veterinarian profile not found.');

        return $vetProfile->load(['user', 'acceptedSpecies', 'clinicServices']);
    }
}
