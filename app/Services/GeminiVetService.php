<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Pet;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GeminiVetService
{
    private const ENDPOINT_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function sourceLabel(string $source): string
    {
        return $source === 'gemini' ? 'Gemini AI' : 'Clinical Fallback Engine';
    }

    public function sanitizeClinicalText(string $text): string
    {
        $clean = preg_replace('/\bBVC(?:\s*(?:reg(?:istration)?\.?|license|number|no\.?|id|#))?\b/i', '', $text) ?? $text;
        $clean = preg_replace('/\bchambers?\b/i', 'Clinic', $clean) ?? $clean;
        $clean = preg_replace('/[ \t]{2,}/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+([,.;:!?])/', '$1', $clean) ?? $clean;

        return trim($clean);
    }

    public function triageFingerprint(int $petId, string $visitReason, string $symptoms): string
    {
        $normReason = mb_strtolower(trim($visitReason));
        $normSymptoms = mb_strtolower(trim((string) (preg_replace('/\s+/', ' ', $symptoms) ?? $symptoms)));

        return hash('sha256', "{$petId}|{$normReason}|{$normSymptoms}");
    }

    public function advisorCacheKey(Pet $pet, string $topic, string $query): string
    {
        $normSpecies = mb_strtolower(trim((string) $pet->species));
        $normTopic = mb_strtolower(trim($topic));
        $normAllergies = mb_strtolower(trim((string) ($pet->allergies ?? '')) ?: 'none');
        $normQuery = mb_strtolower(trim((string) (preg_replace('/\s+/', ' ', $query) ?? $query)));

        return 'petshashto:ai-advisor:'.hash('sha256', "{$normSpecies}|{$normTopic}|{$normAllergies}|{$normQuery}");
    }

    /**
     * Workflow 1: Pre-Visit Symptom Triage (English & Banglish).
     *
     * @return array{
     *     urgency_level: string,
     *     headline: string,
     *     recommended_mode: string,
     *     recommended_mode_label: string,
     *     first_aid_steps: list<string>,
     *     never_do_warnings: list<string>,
     *     source: 'gemini'|'fallback',
     *     source_label: string
     * }
     */
    public function triageSymptoms(Pet $pet, string $visitReason, string $symptoms): array
    {
        $systemPrompt = implode("\n", [
            'You are a triage assistant for Petshashto, a veterinary platform in Bangladesh.',
            'Understand both English and Banglish (Bengali written in Latin script, e.g., bomi, jor, khichuni, napa, peshab bondho, patla paykhana).',
            'Never mention legacy regulatory acronyms (BVC) or use the word chamber; always refer to Clinics.',
            'Respond ONLY as a JSON object with keys:',
            '- urgency_level: one of "CRITICAL", "URGENT", "ROUTINE"',
            '- headline: concise 1-sentence clinical summary',
            '- recommended_mode: one of "clinic", "online", "home"',
            '- first_aid_steps: array of 2-4 immediate safe household steps while waiting for the Veterinarian',
            '- never_do_warnings: array of 2-4 strict Bangladesh "Never Do" warnings (highlight feline Paracetamol/Napa toxicity and any recorded allergies).',
        ]);

        $userPrompt = sprintf(
            "Pet: %s (%s, %s, weight %s kg, age %d months)\nRecorded Allergies: %s\nVisit Reason: %s\nSymptoms (English/Banglish): %s",
            $pet->name,
            $pet->species,
            $pet->breed,
            $pet->weight_kg,
            (int) $pet->age_months,
            $pet->allergies ?: 'None recorded',
            $visitReason,
            trim($symptoms)
        );

        $raw = $this->callGeminiJson($systemPrompt, $userPrompt);
        if ($raw !== null) {
            $normalized = $this->normalizeTriagePayload($raw, 'gemini');
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return $this->fallbackTriage($pet, $visitReason, $symptoms);
    }

    /**
     * Workflow 2: Pet Safety & Bangladesh Vaccine Advisor (30-day cached in Laravel Cache).
     *
     * @return array{
     *     verdict_badge: string,
     *     title: string,
     *     species_explanation: string,
     *     safe_guidance: list<string>,
     *     emergency_note: string,
     *     source: 'gemini'|'fallback',
     *     source_label: string,
     *     cached: bool
     * }
     */
    public function petSafetyAndVaccineAdvisor(Pet $pet, string $topic, string $query): array
    {
        $cacheKey = $this->advisorCacheKey($pet, $topic, $query);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['verdict_badge'], $cached['title'])) {
            $cached['cached'] = true;

            return $cached;
        }

        $topicLabel = $topic === 'vaccine_schedule'
            ? 'Bangladesh Vaccination & Preventive Schedule'
            : 'Toxic Foods, Plants & Human Medicines Check';

        $systemPrompt = implode("\n", [
            'You are the Petshashto Veterinary Safety & Preventive Advisor for Bangladesh households.',
            'Ground every response in the pet species, weight, age, and recorded allergies.',
            'Never mention legacy regulatory acronyms (BVC) or use the word chamber; always refer to Clinics.',
            'Respond ONLY as a JSON object with keys:',
            '- verdict_badge: one of "TOXIC / DANGER", "CAUTION", "SAFE", "ESSENTIAL VACCINE"',
            '- title: short headline summary',
            '- species_explanation: 2-3 sentences explaining toxicity risk or Bangladesh vaccine protocol',
            '- safe_guidance: array of 2-4 actionable household steps',
            '- emergency_note: clear clinical warning on when to book an immediate Clinic visit.',
        ]);

        $userPrompt = sprintf(
            "Topic: %s\nPet: %s (%s, %s, %s kg, %d months old)\nRecorded Allergies: %s\nHousehold Query: %s",
            $topicLabel,
            $pet->name,
            $pet->species,
            $pet->breed,
            $pet->weight_kg,
            (int) $pet->age_months,
            $pet->allergies ?: 'None recorded',
            trim($query)
        );

        $raw = $this->callGeminiJson($systemPrompt, $userPrompt);
        $result = $raw !== null ? $this->normalizeAdvisorPayload($raw, 'gemini') : null;
        if ($result === null) {
            $result = $this->fallbackAdvisor($pet, $topic, $query);
        }

        Cache::put($cacheKey, $result, now()->addDays(PetshashtoTaxonomy::AI_ADVISOR_CACHE_DAYS));
        $result['cached'] = false;

        return $result;
    }

    /**
     * Workflow 3: Optional Consultation Room AI Copilot (SOAP, drug safety, 5-field Rx, unified Care Plan).
     *
     * @return array{
     *     soap_subjective: string,
     *     soap_objective: string,
     *     soap_assessment: string,
     *     soap_plan: string,
     *     safety_warnings: string,
     *     rx_items: list<array{medicine: string, dosage: string, frequency: string, duration: string, notes: string}>,
     *     care_plan_days: int,
     *     care_plan_tasks: list<array{time_of_day: string, task_text: string}>,
     *     diet_and_hydration: string,
     *     red_flags: list<string>,
     *     source: 'gemini'|'fallback',
     *     source_label: string,
     *     cached: bool
     * }
     */
    public function draftConsultationCopilot(
        Appointment $appointment,
        ?string $shorthandNotes = null,
        ?float $recordedWeightKg = null,
        ?float $temperatureC = null,
        bool $regenerate = false,
    ): array {
        $appointment->loadMissing(['pet', 'vet']);
        $pet = $appointment->pet;

        $normNotes = trim((string) (preg_replace('/\s+/', ' ', (string) $shorthandNotes) ?? ''));
        $weightStr = $recordedWeightKg !== null ? number_format($recordedWeightKg, 2) : (string) ($pet?->weight_kg ?? '');
        $tempStr = $temperatureC !== null ? number_format($temperatureC, 1) : '';
        $cacheKey = 'petshashto:ai-copilot:'.hash('sha256', "{$appointment->id}|{$normNotes}|{$weightStr}|{$tempStr}");

        if (! $regenerate) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['soap_subjective'], $cached['soap_assessment'])) {
                $cached['cached'] = true;

                return $cached;
            }
        }

        $systemPrompt = implode("\n", [
            'You are a veterinary clinical copilot assisting a licensed Veterinarian in Bangladesh.',
            'Respect the pet species, recorded weight, and recorded allergies in drug selection and safety warnings.',
            'Never mention legacy regulatory acronyms (BVC) or use the word chamber; always refer to Clinics.',
            'Respond ONLY as a JSON object with keys:',
            '- soap_subjective, soap_objective, soap_assessment, soap_plan, safety_warnings (all strings)',
            '- rx_items: array of objects (empty [] for wellness/vaccination visits), each with keys "medicine", "dosage", "frequency", "duration", "notes"',
            '- care_plan_days: integer between 1 and 14',
            '- care_plan_tasks: array of objects with "time_of_day" ("Morning" | "Evening" | "Anytime") and "task_text"',
            '- diet_and_hydration: string',
            '- red_flags: array of short warning-sign strings.',
        ]);

        $userPrompt = sprintf(
            "Appointment: %s (%s)\nVisit Reason: %s\nIntake Symptoms: %s\nPet: %s (%s, %s, Weight %s kg, Allergies: %s)\nVitals: Weight %s kg, Temp %s C\nVet Shorthand Notes: %s",
            $appointment->booking_code,
            $appointment->consultModeLabel(),
            $appointment->visit_reason,
            $appointment->symptoms,
            $pet?->name ?? 'Patient',
            $pet?->species ?? 'Cat',
            $pet?->breed ?? '',
            $weightStr,
            $pet?->allergies ?: 'None recorded',
            $weightStr ?: 'Not recorded',
            $tempStr !== '' ? $tempStr : 'Not recorded',
            $normNotes !== '' ? $normNotes : 'None provided yet'
        );

        $raw = $this->callGeminiJson($systemPrompt, $userPrompt);
        $result = $raw !== null ? $this->normalizeCopilotPayload($raw, 'gemini') : null;
        if ($result === null) {
            $result = $this->fallbackCopilot($appointment, $normNotes, $recordedWeightKg, $temperatureC);
        }

        Cache::put($cacheKey, $result, now()->addHours(24));
        $result['cached'] = false;

        return $result;
    }

    /**
     * Execute a single JSON-mode Gemini API request, returning null cleanly on blank key, timeout, or error.
     *
     * @return array<string, mixed>|null
     */
    private function callGeminiJson(string $systemPrompt, string $userPrompt): ?array
    {
        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey === '') {
            return null;
        }

        $model = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite')) ?: 'gemini-3.5-flash-lite';
        $url = self::ENDPOINT_BASE.$model.':generateContent';

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post($url, [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $userPrompt]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $text = (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
            if (trim($text) === '') {
                return null;
            }

            $clean = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)) ?? trim($text);
            $decoded = json_decode($clean, true);

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private function normalizeTriagePayload(array $raw, string $source): ?array
    {
        $urgency = strtoupper(trim((string) ($raw['urgency_level'] ?? '')));
        if (! in_array($urgency, PetshashtoTaxonomy::TRIAGE_LEVELS, true)) {
            $urgency = 'URGENT';
        }

        $headline = $this->sanitizeClinicalText((string) ($raw['headline'] ?? ''));
        if ($headline === '') {
            return null;
        }

        $mode = strtolower(trim((string) ($raw['recommended_mode'] ?? 'clinic')));
        if (! in_array($mode, PetshashtoTaxonomy::CONSULT_MODES, true)) {
            $mode = 'clinic';
        }

        $steps = $this->sanitizeStringList($raw['first_aid_steps'] ?? [], 5);
        $warnings = $this->sanitizeStringList($raw['never_do_warnings'] ?? [], 5);
        if ($steps === [] || $warnings === []) {
            return null;
        }

        $resolvedSource = $source === 'gemini' ? 'gemini' : 'fallback';

        return [
            'urgency_level' => $urgency,
            'headline' => $headline,
            'recommended_mode' => $mode,
            'recommended_mode_label' => $this->modeLabel($mode),
            'first_aid_steps' => $steps,
            'never_do_warnings' => $warnings,
            'source' => $resolvedSource,
            'source_label' => $this->sourceLabel($resolvedSource),
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private function normalizeAdvisorPayload(array $raw, string $source): ?array
    {
        $badge = strtoupper(trim((string) ($raw['verdict_badge'] ?? '')));
        if (! in_array($badge, PetshashtoTaxonomy::AI_ADVISOR_VERDICTS, true)) {
            $badge = 'CAUTION';
        }

        $title = $this->sanitizeClinicalText((string) ($raw['title'] ?? ''));
        $explanation = $this->sanitizeClinicalText((string) ($raw['species_explanation'] ?? ''));
        $guidance = $this->sanitizeStringList($raw['safe_guidance'] ?? [], 5);
        $emergency = $this->sanitizeClinicalText((string) ($raw['emergency_note'] ?? ''));

        if ($title === '' || $explanation === '' || $guidance === []) {
            return null;
        }

        $resolvedSource = $source === 'gemini' ? 'gemini' : 'fallback';

        return [
            'verdict_badge' => $badge,
            'title' => $title,
            'species_explanation' => $explanation,
            'safe_guidance' => $guidance,
            'emergency_note' => $emergency !== '' ? $emergency : 'If vomiting, lethargy, or breathing changes appear, book an In-Clinic Consultation immediately.',
            'source' => $resolvedSource,
            'source_label' => $this->sourceLabel($resolvedSource),
            'cached' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private function normalizeCopilotPayload(array $raw, string $source): ?array
    {
        $subjective = $this->sanitizeClinicalText((string) ($raw['soap_subjective'] ?? ''));
        $objective = $this->sanitizeClinicalText((string) ($raw['soap_objective'] ?? ''));
        $assessment = $this->sanitizeClinicalText((string) ($raw['soap_assessment'] ?? ''));
        $plan = $this->sanitizeClinicalText((string) ($raw['soap_plan'] ?? ''));

        if ($subjective === '' || $objective === '' || $assessment === '' || $plan === '') {
            return null;
        }

        $rxItems = [];
        foreach ((array) ($raw['rx_items'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $medicine = $this->sanitizeClinicalText((string) ($row['medicine'] ?? ''));
            if ($medicine === '') {
                continue;
            }
            $rxItems[] = [
                'medicine' => $medicine,
                'dosage' => $this->sanitizeClinicalText((string) ($row['dosage'] ?? '')),
                'frequency' => $this->sanitizeClinicalText((string) ($row['frequency'] ?? '')),
                'duration' => $this->sanitizeClinicalText((string) ($row['duration'] ?? '')),
                'notes' => $this->sanitizeClinicalText((string) ($row['notes'] ?? '')),
            ];
        }

        $tasks = [];
        foreach ((array) ($raw['care_plan_tasks'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $text = $this->sanitizeClinicalText((string) ($row['task_text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $time = trim((string) ($row['time_of_day'] ?? 'Anytime'));
            if (! in_array($time, PetshashtoTaxonomy::CARE_TASK_TIMES, true)) {
                $time = 'Anytime';
            }
            $tasks[] = [
                'time_of_day' => $time,
                'task_text' => $text,
            ];
        }

        $days = max(
            PetshashtoTaxonomy::CARE_PLAN_MIN_DAYS,
            min(PetshashtoTaxonomy::CARE_PLAN_MAX_DAYS, (int) ($raw['care_plan_days'] ?? PetshashtoTaxonomy::CARE_PLAN_DEFAULT_DAYS))
        );

        $resolvedSource = $source === 'gemini' ? 'gemini' : 'fallback';

        return [
            'soap_subjective' => $subjective,
            'soap_objective' => $objective,
            'soap_assessment' => $assessment,
            'soap_plan' => $plan,
            'safety_warnings' => $this->sanitizeClinicalText((string) ($raw['safety_warnings'] ?? '')),
            'rx_items' => $rxItems,
            'care_plan_days' => $days,
            'care_plan_tasks' => $tasks,
            'diet_and_hydration' => $this->sanitizeClinicalText((string) ($raw['diet_and_hydration'] ?? '')),
            'red_flags' => $this->sanitizeStringList($raw['red_flags'] ?? [], 8),
            'source' => $resolvedSource,
            'source_label' => $this->sourceLabel($resolvedSource),
            'cached' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackTriage(Pet $pet, string $visitReason, string $symptoms): array
    {
        $text = mb_strtolower(trim($visitReason.' '.$symptoms));
        $species = (string) $pet->species;

        $criticalKeywords = [
            'seizure', 'convulsion', 'khichuni', 'ognan', 'unconscious', 'collapsed',
            'breathing', 'difficulty breathing', 'gasping', 'shash', 'bish', 'poison',
            'toxin', 'paracetamol', 'napa', 'ibuprofen', 'bleeding', 'rokto',
            'accident', 'hit by', 'trauma', 'peshab bondho', 'cannot urinate', 'blocked',
            'repeated vomiting', 'bar bar bomi', 'bloat', 'pale gum', 'critical',
        ];
        $urgentKeywords = [
            'vomit', 'bomi', 'diarrhea', 'patla', 'paykhana', 'fever', 'jor',
            'refusal to eat', 'not eating', 'khache na', 'khete chay na', 'letharg', 'durbol',
            'limp', 'pain', 'byatha', 'eye', 'chokh', 'ear', 'kan', 'cough', 'kashi',
            'sneez', 'hachi', 'itch', 'chulkani', 'wound', 'dehydrat', 'swelling',
        ];

        $urgency = 'ROUTINE';
        if ($this->containsAny($text, $criticalKeywords) || preg_match('/\bace\b/i', $text) === 1) {
            $urgency = 'CRITICAL';
        } elseif ($this->containsAny($text, $urgentKeywords) || $visitReason === 'Sudden Illness') {
            $urgency = 'URGENT';
        }

        $mode = match ($urgency) {
            'CRITICAL' => 'clinic',
            'URGENT' => in_array($species, ['Bird', 'Rabbit/Exotic'], true) ? 'home' : 'clinic',
            default => in_array($visitReason, ['Vaccination / Booster', 'Surgery / Spay-Neuter Consult'], true) ? 'clinic' : 'online',
        };

        $headline = match ($urgency) {
            'CRITICAL' => "Immediate Clinic stabilization advised for {$pet->name} ({$species}).",
            'URGENT' => "Prompt same-day veterinary assessment advised for {$pet->name} ({$species}).",
            default => "Routine preventive or wellness evaluation appropriate for {$pet->name} ({$species}).",
        };

        $steps = match ($urgency) {
            'CRITICAL' => [
                "Keep {$pet->name} warm, quiet, and minimally handled in a ventilated carrier for immediate transport to the Clinic.",
                'Withhold food temporarily if active vomiting or seizures are occurring, and clear the airway of saliva.',
                'Bring photos or wrappers of any suspected household food, plant, or human tablet ingested.',
            ],
            'URGENT' => [
                'Monitor hydration (gum moisture) and offer small sips of clean water unless actively vomiting.',
                'Track frequency of vomiting, stool changes, urination, and body temperature for the Veterinarian.',
                "Prepare {$pet->name}'s Pet Passport allergy notes before the Consultation.",
            ],
            default => [
                "Keep {$pet->name}'s routine diet and fresh drinking water normal prior to the visit.",
                'Record any recent Preventive Records (vaccines/dewormers) on your Pet Passport.',
            ],
        };

        $warnings = [];
        if ($pet->allergies) {
            $warnings[] = "Strict Allergy Alert: Avoid exposing {$pet->name} to recorded allergen(s): {$pet->allergies}.";
        }
        if ($species === 'Cat') {
            $warnings[] = 'NEVER give human Paracetamol (Napa/Ace) or Ibuprofen to cats—even a fraction of one tablet causes fatal liver failure.';
            $warnings[] = 'Do not force-feed rich milk or cow dairy during vomiting or diarrhea episodes.';
        } elseif ($species === 'Dog') {
            $warnings[] = 'NEVER administer human painkillers (Napa/Paracetamol, Ibuprofen, Diclofenac) to dogs without Veterinarian dosing.';
            $warnings[] = 'Do not offer cooked chicken bones, onion/garlic-spiced food, grapes, or chocolate.';
        } elseif ($species === 'Rabbit/Exotic') {
            $warnings[] = 'NEVER starve or withhold hay/water from a rabbit—gastrointestinal stasis becomes life-threatening rapidly.';
            $warnings[] = 'NEVER give oral Penicillin or Amoxicillin-family antibiotics to rabbits.';
        } else {
            $warnings[] = 'NEVER expose sick birds to mosquito coils, aerosol sprays, or overheating near non-stick Teflon cookware.';
            $warnings[] = 'Avoid handling birds roughly during respiratory distress.';
        }

        return [
            'urgency_level' => $urgency,
            'headline' => $this->sanitizeClinicalText($headline),
            'recommended_mode' => $mode,
            'recommended_mode_label' => $this->modeLabel($mode),
            'first_aid_steps' => array_map($this->sanitizeClinicalText(...), $steps),
            'never_do_warnings' => array_map($this->sanitizeClinicalText(...), $warnings),
            'source' => 'fallback',
            'source_label' => $this->sourceLabel('fallback'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackAdvisor(Pet $pet, string $topic, string $query): array
    {
        $species = (string) $pet->species;
        $normQuery = mb_strtolower(trim($query));
        $normAllergies = mb_strtolower(trim((string) ($pet->allergies ?? '')));

        if ($topic === 'vaccine_schedule') {
            $schedule = match ($species) {
                'Cat' => [
                    'headline' => 'Bangladesh Feline Core Vaccination & Deworming Schedule',
                    'explanation' => "For {$pet->name} (Cat, {$pet->age_months} months), Bangladesh Veterinarians prioritize FVRCP (Tricat Trio) starting at 8–9 weeks with boosters at 12–16 weeks, followed by annual Rabies and FVRCP boosters plus quarterly feline deworming.",
                    'guidance' => [
                        'FVRCP (Cat Flu & Panleukopenia): Initial 2–3 kitten doses 3–4 weeks apart, then annual booster.',
                        'Anti-Rabies Vaccine: Single dose from 12–16 weeks of age, then yearly booster at a Clinic.',
                        'Deworming & Flea/Tick: Broad-spectrum deworming every 3 months for indoor cats (monthly if outdoor access).',
                    ],
                ],
                'Dog' => [
                    'headline' => 'Bangladesh Canine Core Vaccination & Deworming Schedule',
                    'explanation' => "For {$pet->name} (Dog, {$pet->age_months} months), core protection in Bangladesh covers DHPPiL (Distemper, Parvo, Hepatitis, Parainfluenza, Leptospirosis) plus Rabies, with strict anti-parasite control during monsoon humidity.",
                    'guidance' => [
                        'DHPPiL: Puppy series at 6–8, 10–12, and 14–16 weeks, then yearly booster.',
                        'Anti-Rabies Vaccine: From 12 weeks onward with strict annual booster renewal.',
                        'Deworming & Tick Control: Quarterly deworming and regular tick prevention due to Babesia/Ehrlichia risk in Bangladesh.',
                    ],
                ],
                'Rabbit/Exotic' => [
                    'headline' => 'Bangladesh Rabbit & Exotic Preventive Care Guidance',
                    'explanation' => "For {$pet->name} (Rabbit/Exotic, {$pet->age_months} months), focus preventive care at a Clinic on dental molar checks, GI motility support (unlimited hay), nail care, and safe ectoparasite screening.",
                    'guidance' => [
                        'Schedule 6-monthly Clinic dental & GI wellness checks.',
                        'Provide unlimited dry grass/timothy hay and fresh water daily to prevent GI stasis and molar spurs.',
                        'Screen ears and coat for ear mites before introducing new rabbits.',
                    ],
                ],
                default => [
                    'headline' => 'Bangladesh Avian Wellness & Biosecurity Schedule',
                    'explanation' => "For {$pet->name} (Bird, {$pet->age_months} months), Bangladesh avian Veterinarians recommend semi-annual beak/feather weight exams, quarantine for new cage mates, and clean vitamin/mineral supplementation.",
                    'guidance' => [
                        'Book 6-monthly avian weight and feather checkups at an exotic-capable Clinic.',
                        'Quarantine any newly acquired birds for at least 30 days in a separate room.',
                        'Sanitize perches and water bowls daily to prevent bacterial crop or respiratory infections.',
                    ],
                ],
            };

            return [
                'verdict_badge' => 'ESSENTIAL VACCINE',
                'title' => $this->sanitizeClinicalText($schedule['headline']),
                'species_explanation' => $this->sanitizeClinicalText($schedule['explanation']),
                'safe_guidance' => array_map($this->sanitizeClinicalText(...), $schedule['guidance']),
                'emergency_note' => 'Delay live vaccinations if your pet currently has fever, diarrhea, or reduced appetite; book a Clinic Consultation first.',
                'source' => 'fallback',
                'source_label' => $this->sourceLabel('fallback'),
                'cached' => false,
            ];
        }

        // Check Pet Passport recorded allergy overlap first
        if ($normAllergies !== '') {
            $allergyTokens = array_filter(preg_split('/[\s,;\/]+/', $normAllergies) ?: [], fn (string $t): bool => mb_strlen($t) >= 3);
            foreach ($allergyTokens as $token) {
                if (str_contains($normQuery, $token)) {
                    return [
                        'verdict_badge' => 'TOXIC / DANGER',
                        'title' => $this->sanitizeClinicalText("Recorded Allergen Alert for {$pet->name}: {$pet->allergies}"),
                        'species_explanation' => $this->sanitizeClinicalText("Your query matches {$pet->name}'s documented Pet Passport allergy ({$pet->allergies}). Do not administer or feed this item under any circumstance."),
                        'safe_guidance' => [
                            'Check every Clinic Digital Prescription and food ingredient label against recorded allergies.',
                            'Ask an attending Veterinarian for a safe alternative medication class.',
                        ],
                        'emergency_note' => 'If already exposed, monitor for facial swelling, hives, vomiting, or breathing difficulty and visit a Clinic immediately.',
                        'source' => 'fallback',
                        'source_label' => $this->sourceLabel('fallback'),
                        'cached' => false,
                    ];
                }
            }
        }

        $toxicTokens = [
            'paracetamol', 'napa', 'tylenol', 'ibuprofen', 'naproxen', 'diclofenac', 'aspirin',
            'chocolate', 'cocoa', 'onion', 'peyaj', 'garlic', 'roshun', 'grape', 'raisin', 'kismis',
            'lily', 'xylitol', 'caffeine', 'coffee', 'tea', 'alcohol', 'mosquito coil', 'teflon', 'avocado',
            'permethrin', 'antifreeze', 'rat poison', 'marigold', 'aloe',
        ];
        $safeTokens = [
            'boiled chicken', 'chicken breast', 'pumpkin', 'mishti kumra', 'carrot', 'gajor',
            'boiled fish', 'plain rice', 'timothy hay', 'grass hay', 'clean water', 'cucumber', 'shosha',
        ];
        $cautionTokens = [
            'milk', 'dudh', 'bone', 'kata', 'raw', 'spicy', 'oil', 'salt', 'banana', 'apple', 'mango', 'egg',
        ];

        if ($this->containsAny($normQuery, $toxicTokens) || preg_match('/\bace\b/i', $normQuery) === 1) {
            $verdict = 'TOXIC / DANGER';
            $title = $this->sanitizeClinicalText("Toxic Hazard for {$species}: Do Not Give");
            $explanation = "The queried item ({$query}) contains agents known to cause severe organ toxicity or acute poisoning in {$species} pets (for example, human Napa/Paracetamol in cats & dogs, alliums/onion/garlic, grapes, chocolate, lilies, or toxic household fumes).";
            $guidance = [
                'Remove access immediately and store all human medicines, spices, and toxic plants out of reach.',
                'Do NOT induce vomiting at home without direct guidance from a Veterinarian.',
                'Save the packaging or plant sample to show the Clinic team.',
            ];
            $emergency = 'Book an immediate In-Clinic emergency visit if any ingestion is suspected, even before symptoms appear.';
        } elseif ($this->containsAny($normQuery, $safeTokens)) {
            $verdict = 'SAFE';
            $title = $this->sanitizeClinicalText("Generally Safe in Plain Moderation ({$species})");
            $explanation = "Plain, unseasoned {$query} (free of salt, onion, garlic, oil, or chili spices) is generally safe for healthy {$species} households in small portions appropriate for {$pet->weight_kg} kg body weight.";
            $guidance = [
                'Serve plain, well-cooked (for meats/fish) and boneless without oil, onion, garlic, or Bangladeshi masala.',
                'Introduce new foods gradually (under 10% of daily calories) and ensure no conflict with allergies.',
            ];
            $emergency = 'Stop feeding and consult a Veterinarian if vomiting or soft stool develops within 24 hours.';
        } else {
            $isCautionMatch = $this->containsAny($normQuery, $cautionTokens);
            $verdict = 'CAUTION';
            $title = $this->sanitizeClinicalText($isCautionMatch ? "Use Caution for {$species}: {$query}" : "Verify {$query} with a Veterinarian First");
            $explanation = $isCautionMatch
                ? "Items like {$query} frequently trigger digestive upset, choking (bones), or lactose intolerance in Bangladesh household {$species} diets."
                : "Offline safety verification could not confirm zero risk for \"{$query}\" in {$species} patients; treat unverified human foods, plants, or human medicines with strict caution.";
            $guidance = [
                'Avoid giving unverified human tablets, spiced table scraps, milk, or sharp bones.',
                "Cross-check any supplement against {$pet->name}'s species ({$species}) and weight ({$pet->weight_kg} kg).",
            ];
            $emergency = 'Contact a Veterinarian via Tele-Vet or In-Clinic visit before offering unfamiliar items.';
        }

        return [
            'verdict_badge' => $verdict,
            'title' => $this->sanitizeClinicalText($title),
            'species_explanation' => $this->sanitizeClinicalText($explanation),
            'safe_guidance' => array_map($this->sanitizeClinicalText(...), $guidance),
            'emergency_note' => $this->sanitizeClinicalText($emergency),
            'source' => 'fallback',
            'source_label' => $this->sourceLabel('fallback'),
            'cached' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackCopilot(
        Appointment $appointment,
        string $shorthandNotes,
        ?float $recordedWeightKg,
        ?float $temperatureC,
    ): array {
        $pet = $appointment->pet;
        $species = (string) ($pet?->species ?? 'Cat');
        $petName = (string) ($pet?->name ?? 'Patient');
        $weight = $recordedWeightKg !== null ? number_format($recordedWeightKg, 2) : (string) ($pet?->weight_kg ?? '3.50');
        $tempText = $temperatureC !== null ? number_format($temperatureC, 1).' °C' : 'within normal limits';
        $allergies = trim((string) ($pet?->allergies ?? ''));

        $safetyParts = [];
        if ($allergies !== '') {
            $safetyParts[] = "Documented Allergy Alert ({$allergies}): Contraindicated antibiotics/agents must be avoided.";
        }
        $safetyParts[] = match ($species) {
            'Cat' => 'Feline safety: Avoid human Paracetamol (Napa/Ace) and systemic NSAIDs without strict renal clearance.',
            'Rabbit/Exotic' => 'Rabbit/Exotic safety: Avoid oral Penicillin/Amoxicillin antibiotics to protect cecum flora.',
            default => "Weight-check all oral doses carefully for {$weight} kg {$species}.",
        };
        $safetyWarnings = $this->sanitizeClinicalText(implode(' ', $safetyParts));

        $isWellness = in_array($appointment->visit_reason, ['Wellness Exam', 'Vaccination / Booster'], true);

        if ($isWellness) {
            $rxItems = [];
            $careDays = 3;
            $tasks = [
                ['time_of_day' => 'Morning', 'task_text' => 'Monitor appetite, energy, and injection/exam comfort'],
                ['time_of_day' => 'Anytime', 'task_text' => 'Keep fresh drinking water and calm resting space ready'],
            ];
            $assessment = "Preventive wellness consultation for {$petName} ({$species}, {$weight} kg).";
            $plan = 'Cleared for routine preventive care; monitor post-visit comfort for 72 hours.';
        } else {
            $rxItems = [
                [
                    'medicine' => 'ORS Vet Electrolyte Solution',
                    'dosage' => $species === 'Dog' ? '15–20 ml PO' : '5–10 ml PO',
                    'frequency' => 'Twice daily (BD)',
                    'duration' => '5 days',
                    'notes' => 'Offer gently in small sips or mix with wet food',
                ],
            ];
            $careDays = 5;
            $tasks = [
                ['time_of_day' => 'Morning', 'task_text' => 'Assess morning appetite, hydration, and administer supportive care'],
                ['time_of_day' => 'Evening', 'task_text' => 'Offer light evening meal and log stool/symptom changes'],
                ['time_of_day' => 'Anytime', 'task_text' => 'Ensure clean drinking water and allergen-free home environment'],
            ];
            $assessment = "Clinical presentation consistent with {$appointment->visit_reason} ({$petName}, {$species}, {$weight} kg).";
            $plan = 'Supportive hydration and targeted symptom monitoring; recheck at Clinic if signs persist beyond 48–72 hours.';
        }

        $objective = "Weight {$weight} kg; Temp {$tempText}. Attitude alert on {$appointment->consultModeLabel()} evaluation.";
        if ($shorthandNotes !== '') {
            $objective .= " Clinic observations: {$shorthandNotes}.";
        }

        return [
            'soap_subjective' => $this->sanitizeClinicalText($appointment->symptoms ?: $appointment->visit_reason),
            'soap_objective' => $this->sanitizeClinicalText($objective),
            'soap_assessment' => $this->sanitizeClinicalText($assessment),
            'soap_plan' => $this->sanitizeClinicalText($plan),
            'safety_warnings' => $safetyWarnings,
            'rx_items' => $rxItems,
            'care_plan_days' => $careDays,
            'care_plan_tasks' => $tasks,
            'diet_and_hydration' => $species === 'Rabbit/Exotic'
                ? 'Unlimited clean grass/timothy hay and fresh water in heavy ceramic bowls.'
                : 'Small, frequent portions of bland wet food and clean drinking water.',
            'red_flags' => [
                'Repeated vomiting or refusal of water for > 12 hours',
                'Labored open-mouth breathing, extreme lethargy, or collapse',
            ],
            'source' => 'fallback',
            'source_label' => $this->sourceLabel('fallback'),
            'cached' => false,
        ];
    }

    private function modeLabel(string $mode): string
    {
        return match ($mode) {
            'online' => 'Online Tele-Vet',
            'home' => 'Home Visit',
            default => 'In-Clinic',
        };
    }

    /**
     * @param  list<string>  $needles
     */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function sanitizeStringList(mixed $items, int $limit): array
    {
        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            if (! is_string($item) && ! is_numeric($item)) {
                continue;
            }
            $text = $this->sanitizeClinicalText((string) $item);
            if ($text !== '') {
                $clean[] = $text;
            }
            if (count($clean) >= $limit) {
                break;
            }
        }

        return $clean;
    }
}
