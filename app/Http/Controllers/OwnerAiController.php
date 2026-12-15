<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Services\GeminiVetService;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OwnerAiController extends Controller
{
    public function triage(Request $request, GeminiVetService $gemini): JsonResponse
    {
        $validated = $request->validate([
            'pet_id' => ['required', 'integer'],
            'visit_reason' => ['required', 'string', Rule::in(PetshashtoTaxonomy::VISIT_REASONS)],
            'symptoms' => ['required', 'string', 'min:3', 'max:1500'],
            'regenerate' => ['nullable', 'boolean'],
        ]);

        $pet = Pet::withTrashed()->find((int) $validated['pet_id']);
        abort_if(! $pet || (int) $pet->owner_id !== (int) Auth::id(), 403);

        if ($pet->trashed()) {
            return response()->json([
                'message' => 'Archived Pet Passports cannot be triaged for new Appointments. Restore the pet first.',
            ], 422);
        }

        $fingerprint = $gemini->triageFingerprint($pet->id, $validated['visit_reason'], $validated['symptoms']);
        $sessionKey = "ai_triage_preview.{$fingerprint}";

        if (! $request->boolean('regenerate') && $request->session()->has($sessionKey)) {
            $cached = $request->session()->get($sessionKey);
            if (is_array($cached) && isset($cached['urgency_level'])) {
                $cached['cached'] = true;

                return response()->json($cached);
            }
        }

        $triage = $gemini->triageSymptoms($pet, $validated['visit_reason'], $validated['symptoms']);
        $request->session()->put($sessionKey, $triage);
        $triage['cached'] = false;

        return response()->json($triage);
    }

    public function safetyAdvisor(Request $request, Pet $pet, GeminiVetService $gemini): JsonResponse
    {
        abort_unless((int) $pet->owner_id === (int) Auth::id(), 403);

        $validated = $request->validate([
            'topic' => ['required', 'string', Rule::in(PetshashtoTaxonomy::AI_ADVISOR_TOPICS)],
            'query' => ['required', 'string', 'min:2', 'max:400'],
        ]);

        $advice = $gemini->petSafetyAndVaccineAdvisor($pet, $validated['topic'], $validated['query']);

        return response()->json($advice);
    }
}
