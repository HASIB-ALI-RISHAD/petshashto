<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Models\PreventiveRecord;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OwnerPreventiveRecordController extends Controller
{
    public function store(Request $request, Pet $pet): RedirectResponse
    {
        abort_unless((int) $pet->owner_id === (int) Auth::id(), 403);

        $validated = $this->validateRecord($request);

        PreventiveRecord::create(array_merge(
            [
                'pet_id' => $pet->id,
                'vet_id' => null,
            ],
            $this->recordPayload($validated)
        ));

        return redirect()
            ->route('owner.pets.show', $pet)
            ->with('success', 'Preventive Record added to '.$pet->name."'s Pet Passport.");
    }

    public function update(Request $request, PreventiveRecord $record): RedirectResponse
    {
        $pet = $this->authorizeMutableSelfLoggedRecord($record);

        $validated = $this->validateRecord($request);

        $record->update($this->recordPayload($validated));

        return redirect()
            ->route('owner.pets.show', $pet)
            ->with('success', 'Preventive Record updated.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function recordPayload(array $validated): array
    {
        return [
            'item_name' => $validated['item_name'],
            'care_type' => $validated['care_type'],
            'administered_date' => $validated['administered_date'],
            'next_due_date' => $validated['next_due_date'],
            'batch_no' => $this->nullableTrimmed($validated['batch_no'] ?? null),
            'notes' => $this->nullableTrimmed($validated['notes'] ?? null),
        ];
    }

    public function destroy(PreventiveRecord $record): RedirectResponse
    {
        $pet = $this->authorizeMutableSelfLoggedRecord($record);

        $record->delete();

        return redirect()
            ->route('owner.pets.show', $pet)
            ->with('success', 'Preventive Record deleted.');
    }

    private function authorizeMutableSelfLoggedRecord(PreventiveRecord $record): Pet
    {
        $pet = $record->pet()->withTrashed()->first();

        abort_if(
            ! $pet || (int) $pet->owner_id !== (int) Auth::id() || $pet->trashed() || $record->isVetLogged(),
            403,
            'Only self-logged Preventive Records on active pets can be modified.'
        );

        return $pet;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRecord(Request $request): array
    {
        return $request->validate([
            'item_name' => ['required', 'string', 'max:120'],
            'care_type' => ['required', 'string', Rule::in(PetshashtoTaxonomy::PREVENTIVE_CARE_TYPES)],
            'administered_date' => ['required', 'date', 'before_or_equal:today'],
            'next_due_date' => ['required', 'date', 'after_or_equal:administered_date'],
            'batch_no' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function nullableTrimmed(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
