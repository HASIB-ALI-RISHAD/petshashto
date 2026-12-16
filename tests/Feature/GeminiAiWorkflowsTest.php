<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiAiWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createBookingFixtures(): array
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $otherOwner = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vetProfile = VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'offers_online' => true,
            'online_fee' => 450,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 4,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetProfile->syncAcceptedSpecies(['Cat']);

        $milo = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'age_months' => 26,
            'gender' => 'Male',
            'weight_kg' => 3.70,
            'allergies' => 'Penicillin',
        ]);

        return compact('owner', 'otherOwner', 'vetUser', 'vetProfile', 'milo');
    }

    public function test_pre_visit_symptom_triage_preview_reuse_avoids_duplicate_gemini_calls_and_auto_runs_when_skipped(): void
    {
        extract($this->createBookingFixtures());

        config(['services.gemini.key' => 'test-gemini-key']);
        config(['services.gemini.model' => 'gemini-3.5-flash-lite']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'urgency_level' => 'CRITICAL',
                                'headline' => 'Possible acute intoxication in Milo requiring rapid Clinic stabilization.',
                                'recommended_mode' => 'clinic',
                                'first_aid_steps' => [
                                    'Keep Milo calm in a dark ventilated carrier during transport to the Clinic.',
                                    'Bring the medicine strip wrapper for immediate antidote planning.',
                                ],
                                'never_do_warnings' => [
                                    'NEVER give human Paracetamol (Napa/Ace) to cats.',
                                    'Avoid any Penicillin drugs due to recorded Pet Passport allergy.',
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        // Cross-owner & Vet role guards on triage endpoint
        $this->actingAs($otherOwner)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $milo->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => 'Vomiting since morning',
            ])
            ->assertForbidden();

        $this->actingAs($vetUser)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $milo->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => 'Vomiting since morning',
            ])
            ->assertForbidden();

        // 1. First triage preview calls Gemini once
        $this->actingAs($owner)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $milo->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => 'Milo accidentally licked Napa syrup and is vomiting repeatedly.',
            ])
            ->assertOk()
            ->assertJsonPath('urgency_level', 'CRITICAL')
            ->assertJsonPath('source', 'gemini')
            ->assertJsonPath('source_label', 'Gemini AI')
            ->assertJsonPath('cached', false);

        Http::assertSentCount(1);

        // Verify Gemini HTTP header & model URL hygiene
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), 'gemini-3.5-flash-lite:generateContent')
            && $req->hasHeader('x-goog-api-key', 'test-gemini-key'));

        // 2. Repeated preview with whitespace variant hits session preview cache -> zero duplicate API calls
        $this->actingAs($owner)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $milo->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => '  Milo accidentally licked Napa syrup   and is vomiting repeatedly. ',
            ])
            ->assertOk()
            ->assertJsonPath('cached', true);

        Http::assertSentCount(1);

        // 3. Submitting booking for the previewed symptoms reuses stored triage with zero duplicate Gemini calls
        $this->actingAs($owner)
            ->post('/owner/book/'.$vetProfile->id, [
                'pet_id' => $milo->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Sudden Illness',
                'appointment_date' => '2026-12-16',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'Milo accidentally licked Napa syrup and is vomiting repeatedly.',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        Http::assertSentCount(1);

        $firstAppt = Appointment::orderByDesc('id')->firstOrFail();
        $this->assertSame('CRITICAL', $firstAppt->triage_level);
        $this->assertSame('gemini', $firstAppt->ai_triage_json['source'] ?? null);
        $this->assertSame('Gemini AI', $firstAppt->ai_triage_json['source_label'] ?? null);

        // 4. Submitting a second booking WITHOUT previewing runs Gemini triage automatically once on submit
        $this->actingAs($owner)
            ->post('/owner/book/'.$vetProfile->id, [
                'pet_id' => $milo->id,
                'consult_mode' => 'online',
                'visit_reason' => 'Dermatology / Skin Issue',
                'appointment_date' => '2026-12-16',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Mild dry patch on ear tip since yesterday.',
                'payment_method' => 'Nagad',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        Http::assertSentCount(2);
        $secondAppt = Appointment::orderByDesc('id')->firstOrFail();
        $this->assertSame('CRITICAL', $secondAppt->triage_level);
        $this->assertNotNull($secondAppt->ai_triage_json);

        // Consultation Room renders stored Pre-Visit Triage summary card
        $this->actingAs($vetUser)
            ->get('/vet/appointments/'.$firstAppt->id)
            ->assertOk()
            ->assertSee('Pre-Visit Triage Summary')
            ->assertSee('Gemini AI');

        // Booking page surfaces Pre-Visit Symptom Triage Preview button
        $this->actingAs($owner)
            ->get('/owner/book/'.$vetProfile->id)
            ->assertOk()
            ->assertSee('Preview Symptom Triage')
            ->assertSee('/owner/ai/triage');
    }

    public function test_pre_visit_triage_offline_fallback_handles_english_banglish_cat_napa_warning_and_zero_legacy_terms(): void
    {
        extract($this->createBookingFixtures());

        // Blank GEMINI_API_KEY (zero network calls) handles Banglish critical input + cat Napa warning cleanly
        config(['services.gemini.key' => '']);
        Http::fake();

        $triageResp = $this->actingAs($owner)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $milo->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => 'Milo ke napa diyechi, bar bar bomi korche ar durbol lagche',
            ])
            ->assertOk()
            ->assertJsonPath('urgency_level', 'CRITICAL')
            ->assertJsonPath('source', 'fallback')
            ->assertJsonPath('source_label', 'Clinical Fallback Engine');

        Http::assertNothingSent();

        $serialized = json_encode($triageResp->json());
        $this->assertStringContainsStringIgnoringCase('Paracetamol', $serialized);
        $this->assertStringContainsString('Penicillin', $serialized);
        $this->assertStringNotContainsStringIgnoringCase('BVC', $serialized);
        $this->assertStringNotContainsStringIgnoringCase('chamber', $serialized);

        // Also verify automatic fallback when Gemini returns 429 rate-limit error (and cleans BVC/chamber if ever returned elsewhere)
        config(['services.gemini.key' => 'test-key']);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => 'quota'], 429),
        ]);

        $this->actingAs($owner)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $milo->id,
                'visit_reason' => 'Wellness Exam',
                'symptoms' => 'Routine weight and appetite checkup.',
                'regenerate' => true,
            ])
            ->assertOk()
            ->assertJsonPath('urgency_level', 'ROUTINE')
            ->assertJsonPath('source', 'fallback')
            ->assertJsonPath('source_label', 'Clinical Fallback Engine');
    }

    public function test_pet_safety_and_vaccine_advisor_caches_30_days_in_database_store_and_handles_offline_fallback(): void
    {
        extract($this->createBookingFixtures());

        // Switch default cache store to 'database' to verify real SQLite/MariaDB cache table persistence
        config(['cache.default' => 'database']);
        config(['services.gemini.key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'verdict_badge' => 'TOXIC / DANGER',
                                    'title' => 'Easter Lilies are fatally toxic to Cats',
                                    'species_explanation' => 'All parts of lily plants (and vase water) cause acute kidney failure in cats even with BVC old notes or chamber visits.',
                                    'safe_guidance' => [
                                        'Keep lilies completely out of cat households and wash fur if pollen touched.',
                                    ],
                                    'emergency_note' => 'Rush Milo to an In-Clinic emergency chamber immediately.',
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'verdict_badge' => 'ESSENTIAL VACCINE',
                                    'title' => 'FVRCP & Rabies Booster Schedule (Bangladesh)',
                                    'species_explanation' => 'Annual FVRCP and anti-rabies boosters protect indoor cats across Dhaka.',
                                    'safe_guidance' => [
                                        'Confirm healthy appetite and temp before administering vaccine at Clinic.',
                                    ],
                                    'emergency_note' => 'Postpone booster if fever or vomiting is present.',
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push(['error' => 'rate_limited'], 429)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'verdict_badge' => 'CAUTION',
                                    'title' => 'Dairy Cow Milk May Trigger Feline GI Upset',
                                    'species_explanation' => 'Adult cats commonly lack lactase enzyme, leading to loose stool.',
                                    'safe_guidance' => ['Offer fresh clean water instead of cow milk.'],
                                    'emergency_note' => 'Book a Consultation if diarrhea lasts over 24 hours.',
                                ]),
                            ]],
                        ],
                    ]],
                ], 200),
        ]);

        // Cross-owner & Vet blocked
        $this->actingAs($otherOwner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Lily plant',
            ])
            ->assertForbidden();

        $this->actingAs($vetUser)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Lily plant',
            ])
            ->assertForbidden();

        // 1. First query hits Gemini once, sanitizes any BVC/chamber leakage, and writes to DB 'cache' table
        $first = $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Lily plant',
            ])
            ->assertOk()
            ->assertJsonPath('verdict_badge', 'TOXIC / DANGER')
            ->assertJsonPath('source', 'gemini')
            ->assertJsonPath('source_label', 'Gemini AI')
            ->assertJsonPath('cached', false);

        $firstText = json_encode($first->json());
        $this->assertStringNotContainsStringIgnoringCase('BVC', $firstText);
        $this->assertStringNotContainsStringIgnoringCase('chamber', $firstText);
        $this->assertStringContainsString('Clinic', $firstText);

        Http::assertSentCount(1);
        $this->assertDatabaseCount('cache', 1);

        // 2. Repeated query (case/whitespace variant) hits 30-day DB cache with zero extra Gemini calls
        $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => '  lily   plant ',
            ])
            ->assertOk()
            ->assertJsonPath('verdict_badge', 'TOXIC / DANGER')
            ->assertJsonPath('cached', true);

        Http::assertSentCount(1);

        // 2b. Second Pet Parent's cat (different name/weight, same species & Penicillin allergy) hits cache without leaking Milo's name or weight
        $otherCat = Pet::create([
            'owner_id' => $otherOwner->id,
            'name' => 'Snowball',
            'species' => 'Cat',
            'breed' => 'Local Deshi',
            'age_months' => 10,
            'gender' => 'Female',
            'weight_kg' => 2.10,
            'allergies' => 'Penicillin',
        ]);

        $crossPet = $this->actingAs($otherOwner)
            ->postJson('/owner/pets/'.$otherCat->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Lily plant',
            ])
            ->assertOk()
            ->assertJsonPath('cached', true);

        $this->assertStringNotContainsString('3.70', json_encode($crossPet->json()));

        Http::assertSentCount(1);

        // 3. Different query hits Gemini again and adds second DB cache entry
        $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'vaccine_schedule',
                'query' => 'Annual feline booster schedule',
            ])
            ->assertOk()
            ->assertJsonPath('verdict_badge', 'ESSENTIAL VACCINE')
            ->assertJsonPath('cached', false);

        Http::assertSentCount(2);
        $this->assertDatabaseCount('cache', 2);

        // 3b. Transient Gemini 429 error on Advisor must NOT poison the 30-day cache once Gemini recovers
        $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Fresh cow milk',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'fallback');

        $this->assertDatabaseCount('cache', 2);

        $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Fresh cow milk',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'gemini')
            ->assertJsonPath('cached', false);

        $this->assertDatabaseCount('cache', 3);

        // 4. Blank key exercises offline clinical fallbacks: recorded allergy (Penicillin) + Cat Napa + Safe Boiled Chicken (and zero leakage of pet name/weight)
        config(['services.gemini.key' => '']);
        Http::fake();

        $allergyResp = $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Can Milo take Penicillin syrup?',
            ])
            ->assertOk()
            ->assertJsonPath('verdict_badge', 'TOXIC / DANGER')
            ->assertJsonPath('source', 'fallback')
            ->assertJsonPath('source_label', 'Clinical Fallback Engine');

        $this->assertStringContainsString('Penicillin', json_encode($allergyResp->json()));
        $this->assertStringNotContainsString('Milo', json_encode($allergyResp->json()));

        $napaResp = $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Human Napa tablet',
            ])
            ->assertOk()
            ->assertJsonPath('verdict_badge', 'TOXIC / DANGER')
            ->assertJsonPath('source', 'fallback');

        $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Boiled chicken without spices',
            ])
            ->assertOk()
            ->assertJsonPath('verdict_badge', 'SAFE')
            ->assertJsonPath('source', 'fallback');

        $vaccineResp = $this->actingAs($owner)
            ->postJson('/owner/pets/'.$milo->id.'/ai-advisor', [
                'topic' => 'vaccine_schedule',
                'query' => 'Feline core vaccine schedule',
            ])
            ->assertOk()
            ->assertJsonPath('verdict_badge', 'ESSENTIAL VACCINE')
            ->assertJsonPath('source', 'fallback');

        foreach ([$allergyResp, $napaResp, $vaccineResp] as $resp) {
            $body = json_encode($resp->json());
            $this->assertStringNotContainsStringIgnoringCase('BVC', $body);
            $this->assertStringNotContainsStringIgnoringCase('chamber', $body);
        }

        // Pet Passport page renders Pet Safety & Vaccine Advisor UI
        $this->actingAs($owner)
            ->get('/owner/pets/'.$milo->id)
            ->assertOk()
            ->assertSee('Pet Safety &amp; Vaccine Advisor', false)
            ->assertSee('/owner/pets/'.$milo->id.'/ai-advisor');
    }

    public function test_consultation_room_ai_copilot_returns_5_field_rx_and_care_plan_supports_caching_regenerate_offline_fallback_and_non_destructive_ui(): void
    {
        extract($this->createBookingFixtures());

        $otherVetUser = User::create([
            'name' => 'Dr. Farzana Karim',
            'email' => 'farzana@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);

        $appt = Appointment::create([
            'booking_code' => 'PS-COP01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Acute vomiting and mild fever since last night.',
            'triage_level' => 'URGENT',
            'status' => 'in_progress',
        ]);

        // Consultation Room renders Draft with AI button + non-destructive merge controls
        $this->actingAs($vetUser)
            ->get('/vet/appointments/'.$appt->id)
            ->assertOk()
            ->assertSee('Draft with AI')
            ->assertSee('Replace existing draft')
            ->assertSee('Fill empty fields &amp; append AI rows', false)
            ->assertSee('/vet/appointments/'.$appt->id.'/ai-soap');

        // Cross-vet & Owner forbidden
        $this->actingAs($otherVetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', [])
            ->assertForbidden();
        $this->actingAs($owner)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', [])
            ->assertForbidden();

        // Live mocked Gemini Copilot response
        config(['services.gemini.key' => 'test-gemini-key']);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'soap_subjective' => '26m Persian cat presenting with acute overnight vomiting.',
                                'soap_objective' => 'Temp 38.9 C, weight 3.70 kg, mild epigastric sensitivity.',
                                'soap_assessment' => 'Acute feline gastritis.',
                                'soap_plan' => 'Antiemetic therapy and bland wet diet transition for 5 days.',
                                'safety_warnings' => 'Avoid Penicillin antibiotics (recorded allergy) and human Paracetamol/Napa.',
                                'rx_items' => [[
                                    'medicine' => 'Ondansetron Vet Syrup',
                                    'dosage' => '0.5 ml PO',
                                    'frequency' => 'Twice daily (BD)',
                                    'duration' => '3 days',
                                    'notes' => '15 min before meal',
                                ]],
                                'care_plan_days' => 5,
                                'care_plan_tasks' => [
                                    ['time_of_day' => 'Morning', 'task_text' => 'Give Ondansetron before morning wet food'],
                                    ['time_of_day' => 'Evening', 'task_text' => 'Repeat evening antiemetic dose and monitor hydration'],
                                    ['time_of_day' => 'Anytime', 'task_text' => 'Keep fresh drinking water clean'],
                                ],
                                'diet_and_hydration' => 'Boiled chicken puree in small frequent portions.',
                                'red_flags' => ['Bloody emesis', 'Water refusal > 12h'],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $first = $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', [
                'shorthand_notes' => 'Mild epigastric tenderness',
                'recorded_weight_kg' => 3.70,
                'temperature_c' => 38.9,
            ])
            ->assertOk()
            ->assertJsonPath('source', 'gemini')
            ->assertJsonPath('source_label', 'Gemini AI')
            ->assertJsonPath('cached', false)
            ->assertJsonPath('rx_items.0.medicine', 'Ondansetron Vet Syrup')
            ->assertJsonPath('care_plan_tasks.0.time_of_day', 'Morning')
            ->assertJsonPath('care_plan_days', 5);

        Http::assertSentCount(1);

        // Repeat with same inputs hits cache (zero duplicate calls)
        $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', [
                'shorthand_notes' => 'Mild epigastric tenderness',
                'recorded_weight_kg' => 3.70,
                'temperature_c' => 38.9,
            ])
            ->assertOk()
            ->assertJsonPath('cached', true);

        Http::assertSentCount(1);

        // Explicit regenerate triggers fresh Gemini call
        $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', [
                'shorthand_notes' => 'Mild epigastric tenderness',
                'recorded_weight_kg' => 3.70,
                'temperature_c' => 38.9,
                'regenerate' => true,
            ])
            ->assertOk()
            ->assertJsonPath('cached', false);

        Http::assertSentCount(2);

        // Blank GEMINI_API_KEY triggers offline clinical fallback cleanly with allergy warning & zero BVC/chamber
        config(['services.gemini.key' => '']);
        Http::fake();

        $fallbackResp = $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', [
                'shorthand_notes' => 'Offline shift checkup',
                'recorded_weight_kg' => 3.70,
                'temperature_c' => 38.6,
            ])
            ->assertOk()
            ->assertJsonPath('source', 'fallback')
            ->assertJsonPath('source_label', 'Clinical Fallback Engine');

        Http::assertNothingSent();
        $fallbackJson = json_encode($fallbackResp->json());
        $this->assertStringContainsString('Penicillin', $fallbackJson);
        $this->assertStringNotContainsStringIgnoringCase('BVC', $fallbackJson);
        $this->assertStringNotContainsStringIgnoringCase('chamber', $fallbackJson);

        // Signing Consultation with ai_source='fallback' surfaces subtle Clinical Fallback Engine badge on Rx view
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'recorded_weight_kg' => 3.70,
                'soap_subjective' => $fallbackResp->json('soap_subjective'),
                'soap_objective' => $fallbackResp->json('soap_objective'),
                'soap_assessment' => $fallbackResp->json('soap_assessment'),
                'soap_plan' => $fallbackResp->json('soap_plan'),
                'safety_warnings' => $fallbackResp->json('safety_warnings'),
                'rx_items' => $fallbackResp->json('rx_items'),
                'care_plan_days' => $fallbackResp->json('care_plan_days'),
                'care_plan_diet' => $fallbackResp->json('diet_and_hydration'),
                'care_plan_red_flags' => $fallbackResp->json('red_flags'),
                'tasks' => $fallbackResp->json('care_plan_tasks'),
                'ai_source' => 'fallback',
            ])
            ->assertRedirect();

        $record = MedicalRecord::where('appointment_id', $appt->id)->firstOrFail();
        $this->assertSame('fallback', $record->ai_source);

        $this->actingAs($owner)
            ->get('/prescriptions/'.$record->id)
            ->assertOk()
            ->assertSee('Clinical Fallback Engine Copilot');

        // Locked after 24h forbids AI Copilot calls
        Carbon::setTestNow('2026-12-17 12:00:00');
        $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', [])
            ->assertForbidden();

        // Removed v1 AI routes remain 404
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/ai-brief')
            ->assertNotFound();
    }
}
