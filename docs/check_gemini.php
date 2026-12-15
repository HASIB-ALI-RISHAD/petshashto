<?php

/**
 * Petshashto v2 — Gemini AI Clinical Workflows & Fallback Health Check
 *
 * Run from repo root:
 *   php docs/check_gemini.php
 *
 * Exercises all 3 surviving v2 AI workflows cleanly in memory without persisting
 * rows or printing raw secret values.
 */

use App\Models\Appointment;
use App\Models\Pet;
use App\Services\GeminiVetService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Cache;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

// Keep manual health checks isolated from petshashto_db's database cache table.
Cache::setDefaultDriver('array');

/** @var GeminiVetService $service */
$service = $app->make(GeminiVetService::class);

$model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
$keyStatus = trim((string) config('services.gemini.key', '')) !== ''
    ? 'CONFIGURED'
    : 'BLANK (offline fallback mode)';

echo "=== Petshashto v2 — Gemini AI Health Check ===\n";
echo "Model: {$model}\n";
echo "GEMINI_API_KEY: {$keyStatus}\n\n";

$milo = new Pet([
    'name' => 'Milo',
    'species' => 'Cat',
    'breed' => 'Persian Longhair',
    'age_months' => 26,
    'weight_kg' => 3.70,
    'allergies' => 'Penicillin',
]);

$sampleAppointment = new Appointment([
    'id' => 999999,
    'booking_code' => 'PS-CHECK01',
    'consult_mode' => 'clinic',
    'visit_reason' => 'Sudden Illness',
    'symptoms' => 'Repeated vomiting and refusal to eat since morning.',
    'triage_level' => 'CRITICAL',
]);
$sampleAppointment->setRelation('pet', $milo);

$failures = 0;

$assertClean = static function (string $workflow, array $payload, array $requiredKeys) use (&$failures): void {
    $missing = array_values(array_filter($requiredKeys, static fn (string $k): bool => ! array_key_exists($k, $payload)));
    $serialized = json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '';
    $hasLegacy = (bool) preg_match('/\b(bvc|chamber)\b/i', $serialized);

    if ($missing !== [] || $hasLegacy) {
        $failures++;
        echo "[FAIL] {$workflow}: missing=[".implode(', ', $missing).'], legacy_terms='.($hasLegacy ? 'YES' : 'NO')."\n";

        return;
    }

    $source = $payload['source'] ?? 'unknown';
    $label = $payload['source_label'] ?? 'Unknown';
    echo "[PASS] {$workflow} -> source={$source} ({$label})\n";
};

// 1. Pre-Visit Symptom Triage
$triage = $service->triageSymptoms(
    $milo,
    'Sudden Illness',
    'Milo bomi korche since morning, should I give Napa?'
);
$assertClean('1. Pre-Visit Symptom Triage', $triage, [
    'urgency_level',
    'headline',
    'recommended_mode',
    'first_aid_steps',
    'never_do_warnings',
    'source',
    'source_label',
]);

// 2. Pet Safety & Vaccine Advisor
$advisor = $service->petSafetyAndVaccineAdvisor(
    $milo,
    'food_plant_medicine',
    'Can I give human Paracetamol (Napa) to my cat for fever?'
);
$assertClean('2. Pet Safety & Vaccine Advisor', $advisor, [
    'verdict_badge',
    'title',
    'species_explanation',
    'safe_guidance',
    'emergency_note',
    'source',
    'source_label',
]);

// 3. Consultation Room AI Copilot
$copilot = $service->draftConsultationCopilot(
    $sampleAppointment,
    'Vomiting x3, mild dehydration, temp 38.9C',
    3.70,
    38.9
);
$assertClean('3. Consultation Room AI Copilot', $copilot, [
    'soap_subjective',
    'soap_objective',
    'soap_assessment',
    'soap_plan',
    'safety_warnings',
    'rx_items',
    'care_plan_tasks',
    'diet_and_hydration',
    'red_flags',
    'source',
    'source_label',
]);

echo "\nHealth check finished with {$failures} failure(s).\n";

exit($failures === 0 ? 0 : 1);
