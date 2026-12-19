<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\CarePlanCheckoff;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PromoCode;
use App\Models\PromoCodeRedemption;
use App\Models\User;
use App\Models\VetProfile;
use App\Services\GeminiVetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QaM2BookingPromoCheckoffAndAiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{ownerA: User, ownerB: User, vetUser: User, vet: VetProfile, cat: Pet, dog: Pet}
     */
    private function seedBookingEnvironment(int $slotsPerWindow = 2): array
    {
        Carbon::setTestNow('2026-12-16 10:00:00'); // Wednesday

        $ownerA = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $ownerB = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vet = VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'offers_online' => true,
            'online_fee' => 450,
            'offers_home_visit' => false,
            'home_visit_fee' => 1400,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => $slotsPerWindow,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vet->syncAcceptedSpecies(['Cat', 'Dog']);

        $cat = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
            'allergies' => 'Penicillin',
        ]);

        $dog = Pet::create([
            'owner_id' => $ownerB->id,
            'name' => 'Rex',
            'species' => 'Dog',
            'breed' => 'Deshi',
            'age_months' => 18,
            'gender' => 'Male',
            'weight_kg' => 12.00,
        ]);

        return compact('ownerA', 'ownerB', 'vetUser', 'vet', 'cat', 'dog');
    }

    public function test_availability_and_booking_reject_invalid_dates_array_inputs_bad_payment_methods_and_enforce_slot_saturation_burst(): void
    {
        extract($this->seedBookingEnvironment(slotsPerWindow: 2));

        // 1. Date validation boundaries on public availability endpoint
        $this->getJson('/vets/'.$vet->id.'/availability?date=2026-02-30')->assertStatus(422);
        $this->getJson('/vets/'.$vet->id.'/availability?date=2026-12-15')->assertStatus(422); // today - 1
        $this->getJson('/vets/'.$vet->id.'/availability?date=2027-01-16')->assertStatus(422); // today + 31

        $this->getJson('/vets/'.$vet->id.'/availability?date=2026-12-16')
            ->assertOk()
            ->assertJsonPath('date', '2026-12-16')
            ->assertJsonPath('open_weekday', true);

        $this->getJson('/vets/'.$vet->id.'/availability?date=2027-01-15') // today + 30
            ->assertOk()
            ->assertJsonPath('date', '2027-01-15');

        // Array query inputs must not trigger Array to string conversion HTTP 500
        $this->getJson('/vets/'.$vet->id.'/availability?date[]=2026-12-16')->assertStatus(422);
        $this->actingAs($ownerA)
            ->get('/owner/book/'.$vet->id.'?date[]=2026-12-16&consult_mode[]=clinic&visit_reason[]=Follow-up')
            ->assertOk();

        // 2. Booking validation rejections
        $base = [
            'pet_id' => $cat->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Mild fever',
            'payment_method' => 'bKash',
            'policy_ack' => '1',
        ];

        // Invalid calendar date, today-1, today+31, closed weekday (Friday 2026-12-18), unconfigured window
        foreach (['2026-02-30', '2026-12-15', '2027-01-16', '2026-12-18'] as $badDate) {
            $this->actingAs($ownerA)
                ->post('/owner/book/'.$vet->id, array_merge($base, ['appointment_date' => $badDate]))
                ->assertSessionHasErrors('appointment_date');
        }

        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, array_merge($base, ['time_window' => 'Night Tele-Slot (9PM-11PM)']))
            ->assertSessionHasErrors('time_window');

        // Invalid / missing / spoofed Promo Waived payment_method when online_paid_amount > 0
        foreach ([null, 'Cash', 'Promo Waived'] as $badMethod) {
            $payload = $base;
            if ($badMethod === null) {
                unset($payload['payment_method']);
            } else {
                $payload['payment_method'] = $badMethod;
            }

            $this->actingAs($ownerA)
                ->post('/owner/book/'.$vet->id, $payload)
                ->assertSessionHasErrors('payment_method');
        }

        $this->assertDatabaseCount('appointments', 0);

        // 3. Slot saturation burst: slots_per_window = 2, 5 rapid attempts -> exactly 2 succeed, 3 fail cleanly
        $successCount = 0;
        $rejectedCount = 0;
        for ($i = 1; $i <= 5; $i++) {
            $resp = $this->actingAs($ownerA)->post('/owner/book/'.$vet->id, array_merge($base, [
                'symptoms' => 'Burst attempt #'.$i,
            ]));
            if ($resp->isRedirect() && ! session('errors')) {
                $successCount++;
            } else {
                $resp->assertSessionHasErrors('time_window');
                $rejectedCount++;
            }
        }

        $this->assertSame(2, $successCount);
        $this->assertSame(3, $rejectedCount);
        $this->assertDatabaseCount('appointments', 2);

        // Cancelling one appointment frees a slot for a new booking
        $firstAppt = Appointment::firstOrFail();
        $firstAppt->cancelAndRefund('vet', 'Schedule adjustment');

        $this->actingAs($ownerB)
            ->post('/owner/book/'.$vet->id, array_merge($base, [
                'pet_id' => $dog->id,
                'symptoms' => 'Replacement slot booking',
            ]))
            ->assertRedirect();

        $this->assertDatabaseCount('appointments', 3);
    }

    public function test_promo_code_boundaries_tele_vet_math_array_inputs_saturation_and_cancellation_release(): void
    {
        extract($this->seedBookingEnvironment(slotsPerWindow: 5));

        $todayValid = PromoCode::create([
            'code' => 'TODAY25',
            'discount_type' => 'percent',
            'discount_value' => 25,
            'expires_at' => '2026-12-16', // exact today boundary -> valid
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'YEST10',
            'discount_type' => 'flat',
            'discount_value' => 10,
            'expires_at' => '2026-12-15', // today - 1 -> expired
            'is_active' => true,
        ]);
        $free100 = PromoCode::create([
            'code' => 'FREE100',
            'discount_type' => 'flat',
            'discount_value' => 150, // > 100 deposit -> capped at 100
            'max_uses' => 2,
            'is_active' => true,
        ]);
        $oneShot = PromoCode::create([
            'code' => 'ONCE50',
            'discount_type' => 'flat',
            'discount_value' => 50,
            'max_uses' => 1,
            'is_active' => true,
        ]);

        // Array payload on /owner/promo/validate must not trigger Array to string conversion HTTP 500
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', ['code' => ['TODAY25'], 'consult_mode' => ['online']])
            ->assertStatus(422);

        // Exact expires_at == today is valid; today - 1 is expired
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', [
                'code' => '  today25 ',
                'consult_mode' => 'online',
                'vet_profile_id' => $vet->id,
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'code' => 'TODAY25',
                'discount_amount' => 25,
                'deposit_after_discount' => 75,
                'online_payable' => 525, // 75 + 450
            ]);

        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', ['code' => 'YEST10'])
            ->assertStatus(422)
            ->assertJsonPath('valid', false);

        // Tele-Vet with FREE100 still requires online payment of online_fee (450), so Promo Waived payment_method is rejected
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', [
                'code' => 'FREE100',
                'consult_mode' => 'online',
                'vet_profile_id' => $vet->id,
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'discount_amount' => 100,
                'deposit_after_discount' => 0,
                'online_payable' => 450,
            ]);

        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $cat->id,
                'consult_mode' => 'online',
                'visit_reason' => 'Sudden Illness',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'Tele-vet promo test',
                'promo_code' => 'FREE100',
                'payment_method' => 'Promo Waived',
                'policy_ack' => '1',
            ])
            ->assertSessionHasErrors('payment_method');

        // Global max_uses=1 saturation: Owner A redeems ONCE50, Owner B is blocked
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $cat->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'First redemption',
                'promo_code' => ' once50 ',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($ownerB)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $dog->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'Blocked redemption',
                'promo_code' => 'ONCE50',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertSessionHasErrors('promo_code');

        // Cancelling Owner A's appointment deletes the redemption and restores eligibility
        $apptA = Appointment::where('owner_id', $ownerA->id)->firstOrFail();
        $apptA->cancelAndRefund('vet', 'Vet unavailable');

        $this->assertDatabaseMissing('promo_code_redemptions', [
            'promo_code_id' => $oneShot->id,
            'user_id' => $ownerA->id,
        ]);

        // Owner A can now redeem ONCE50 again cleanly
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $cat->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Re-redeem after refund',
                'promo_code' => 'ONCE50',
                'payment_method' => 'Nagad',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('promo_code_redemptions', [
            'promo_code_id' => $oneShot->id,
            'user_id' => $ownerA->id,
        ]);

        // Verify unused TODAY25 & FREE100 check on In-Clinic 100% waiver
        $this->actingAs($ownerB)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $dog->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Full waiver check',
                'promo_code' => 'FREE100',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        $waivedInvoice = Invoice::orderByDesc('id')->firstOrFail();
        $this->assertSame(0, $waivedInvoice->online_paid_amount);
        $this->assertSame('Promo Waived', $waivedInvoice->payment_method);
        $this->assertSame(600, $waivedInvoice->due_at_visit_amount);
    }

    public function test_care_plan_checkoff_enforces_bounds_ownership_and_handles_duplicate_insert_race_without_500(): void
    {
        extract($this->seedBookingEnvironment());

        $appt = Appointment::create([
            'booking_code' => 'PS-CPQA1',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Ear check',
            'status' => 'completed',
        ]);
        $record = MedicalRecord::create([
            'appointment_id' => $appt->id,
            'pet_id' => $cat->id,
            'vet_id' => $vetUser->id,
            'recorded_weight_kg' => 3.70,
            'soap_subjective' => 'Head shaking.',
            'soap_objective' => 'Mild inflammation.',
            'soap_assessment' => 'Mild Otitis',
            'soap_plan' => 'Ear drops.',
            'rx_items' => [],
            'care_plan_days' => 3,
            'vet_signed_at' => now(),
        ]);
        $record->syncCarePlanTasks([
            ['id' => null, 'time_of_day' => 'Morning', 'task_text' => 'Morning drops'],
            ['id' => null, 'time_of_day' => 'Evening', 'task_text' => 'Evening wipe'],
        ]);
        $task = $record->carePlanTasks()->firstOrFail();

        // Day bounds & invalid inputs -> 422
        foreach ([0, -1, 4, 'abc', null] as $badDay) {
            $payload = $badDay === null ? [] : ['day_number' => $badDay];
            $this->actingAs($ownerA)
                ->postJson('/owner/care-tasks/'.$task->id.'/checkoff', $payload)
                ->assertStatus(422);
        }

        // Cross-owner & vet -> 403
        $this->actingAs($ownerB)->postJson('/owner/care-tasks/'.$task->id.'/checkoff', ['day_number' => 1])->assertForbidden();
        $this->actingAs($vetUser)->postJson('/owner/care-tasks/'.$task->id.'/checkoff', ['day_number' => 1])->assertForbidden();

        // Rapid toggle burst (10 sequential calls -> zero errors, final state unchecked)
        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($ownerA)
                ->postJson('/owner/care-tasks/'.$task->id.'/checkoff', ['day_number' => 1])
                ->assertOk()
                ->assertJsonPath('checked', $i % 2 === 1);
        }
        $this->assertSame(0, CarePlanCheckoff::count());

        // Simulate concurrent phantom-insert race: another worker inserts (task_id, day_number=2)
        // after lockForUpdate()->first() returned null and right before CarePlanCheckoff::create() runs.
        $injected = false;
        CarePlanCheckoff::creating(function (CarePlanCheckoff $model) use (&$injected): void {
            if ($injected) {
                return;
            }
            $injected = true;
            DB::table('care_plan_checkoffs')->insert([
                'care_plan_task_id' => $model->care_plan_task_id,
                'day_number' => $model->day_number,
                'completed_at' => now(),
            ]);
        });

        try {
            $this->actingAs($ownerA)
                ->postJson('/owner/care-tasks/'.$task->id.'/checkoff', ['day_number' => 2])
                ->assertOk()
                ->assertJsonPath('task_id', $task->id)
                ->assertJsonPath('day_number', 2)
                ->assertJsonPath('checked', true)
                ->assertJsonPath('completed_count', 1)
                ->assertJsonPath('total_count', 2);
        } finally {
            CarePlanCheckoff::flushEventListeners();
        }

        // Archived pet still renders cleanly on /owner/care-plans
        $cat->delete();
        $this->actingAs($ownerA)
            ->get('/owner/care-plans')
            ->assertOk()
            ->assertSee('(Archived)')
            ->assertSee('Mild Otitis');
    }

    public function test_ai_workflows_offline_fallback_and_sanitizer(): void
    {
        extract($this->seedBookingEnvironment());

        // Blank GEMINI_API_KEY offline fallbacks across triage & advisor (zero network calls)
        config(['services.gemini.key' => '']);
        Http::fake();

        $triageFallback = $this->actingAs($ownerA)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $cat->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => 'Bomi korche ar peshab bondho hoye geche',
            ])
            ->assertOk()
            ->assertJsonPath('urgency_level', 'CRITICAL')
            ->assertJsonPath('source', 'fallback');

        Http::assertNothingSent();
        $this->assertStringNotContainsStringIgnoringCase('BVC', json_encode($triageFallback->json()));
        $this->assertStringNotContainsStringIgnoringCase('chamber', json_encode($triageFallback->json()));

        // Archived pet rejected from triage with 422
        $cat->delete();
        $this->actingAs($ownerA)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $cat->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => 'Archived pet check',
            ])
            ->assertStatus(422);
        $cat->restore();

        // Sanitizer strips BVC & chamber -> Clinic
        $gemini = app(GeminiVetService::class);
        $sanitized = $gemini->sanitizeClinicalText('Visit a BVC registered vet chamber or chambers soon.');
        $this->assertStringNotContainsStringIgnoringCase('BVC', $sanitized);
        $this->assertStringNotContainsStringIgnoringCase('chamber', $sanitized);
        $this->assertStringContainsString('Clinic', $sanitized);

        // Blank-key Consultation Copilot fallback
        $appt = Appointment::create([
            'booking_code' => 'PS-COPQA',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Vomiting',
            'status' => 'in_progress',
        ]);
        $copilotFallback = $gemini->draftConsultationCopilot($appt, 'Mild dehydration', 3.70, 38.8);
        $this->assertSame('fallback', $copilotFallback['source']);
        $this->assertStringNotContainsStringIgnoringCase('BVC', json_encode($copilotFallback));
        $this->assertStringNotContainsStringIgnoringCase('chamber', json_encode($copilotFallback));
    }

    public function test_ai_workflows_handle_http_errors_malformed_and_wrong_shape_json_and_session_reuse(): void
    {
        extract($this->seedBookingEnvironment());

        config(['services.gemini.key' => 'test-key']);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => 'server_error'], 500)
                ->push(['candidates' => [['content' => ['parts' => [['text' => '{not-valid-json']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'urgency_level' => ['CRITICAL'],
                    'headline' => ['Array instead of string'],
                    'recommended_mode' => ['clinic'],
                    'first_aid_steps' => [['nested']],
                    'never_do_warnings' => [['nested']],
                ])]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'verdict_badge' => ['SAFE'],
                    'title' => ['Array title'],
                    'species_explanation' => ['Array explanation'],
                    'safe_guidance' => [['nested']],
                    'emergency_note' => ['Array note'],
                ])]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'soap_subjective' => ['Array subj'],
                    'soap_objective' => ['Array obj'],
                    'soap_assessment' => ['Array assess'],
                    'soap_plan' => ['Array plan'],
                ])]]]]]], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'urgency_level' => 'URGENT',
                                    'headline' => 'Same-day check advised.',
                                    'recommended_mode' => 'clinic',
                                    'first_aid_steps' => ['Keep calm.', 'Offer water.'],
                                    'never_do_warnings' => ['No Napa.', 'Avoid Penicillin.'],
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
                                    'urgency_level' => 'URGENT',
                                    'headline' => 'Updated symptom check.',
                                    'recommended_mode' => 'clinic',
                                    'first_aid_steps' => ['Keep calm.', 'Offer water.'],
                                    'never_do_warnings' => ['No Napa.', 'Avoid Penicillin.'],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200),
        ]);

        // 1. 500 response -> fallback
        $this->actingAs($ownerA)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $cat->id,
                'visit_reason' => 'Wellness Exam',
                'symptoms' => 'Case one HTTP 500',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'fallback');

        // 2. Malformed JSON -> fallback
        $this->actingAs($ownerA)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $cat->id,
                'visit_reason' => 'Wellness Exam',
                'symptoms' => 'Case two malformed JSON',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'fallback');

        // 3. Wrong-shape nested arrays in triage JSON -> fallback (must not throw Array to string conversion 500)
        $this->actingAs($ownerA)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $cat->id,
                'visit_reason' => 'Wellness Exam',
                'symptoms' => 'Case three array-typed JSON fields',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'fallback');

        // 4. Wrong-shape nested arrays in advisor JSON -> fallback (must not throw Array to string conversion 500)
        $this->actingAs($ownerA)
            ->postJson('/owner/pets/'.$cat->id.'/ai-advisor', [
                'topic' => 'food_plant_medicine',
                'query' => 'Boiled pumpkin',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'fallback');

        // 5. Wrong-shape nested arrays in copilot JSON -> fallback (must not throw Array to string conversion 500)
        $appt = Appointment::create([
            'booking_code' => 'PS-COPQA2',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Vomiting',
            'status' => 'in_progress',
        ]);
        $copilot = app(GeminiVetService::class)->draftConsultationCopilot($appt, 'Notes', 3.70, 38.8);
        $this->assertSame('fallback', $copilot['source']);

        // 6. Preview session reuse vs mismatch on booking submit
        $this->actingAs($ownerA)
            ->postJson('/owner/ai/triage', [
                'pet_id' => $cat->id,
                'visit_reason' => 'Sudden Illness',
                'symptoms' => 'Sneezing since morning',
            ])
            ->assertOk()
            ->assertJsonPath('source', 'gemini')
            ->assertJsonPath('cached', false);

        Http::assertSentCount(6);

        // Changing symptoms on submit misses session preview and calls Gemini once for the new symptoms
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $cat->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Sudden Illness',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'Sneezing and watery eyes now',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        Http::assertSentCount(7);

        // Original preview still matches exact original symptoms on a second booking (reuses session -> 0 new calls)
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $cat->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Sudden Illness',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Sneezing since morning',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        Http::assertSentCount(7);
    }

    public function test_create_blade_js_escaping_null_guards_xss_protection_and_invoice_idor(): void
    {
        extract($this->seedBookingEnvironment());

        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin.qa@example.com',
            'role' => 'admin',
            'password' => 'password',
        ]);
        $otherVet = User::create([
            'name' => 'Other Vet',
            'email' => 'othervet.qa@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);

        // 1. Booking page JS must escape availabilityStatus.innerHTML interpolations & null-guard onlineFeeRow
        $createPage = $this->actingAs($ownerA)->get('/owner/book/'.$vet->id);
        $createPage->assertOk();
        $html = $createPage->getContent();

        $this->assertMatchesRegularExpression('/escapeHtml\(\s*payload\.message/', $html);
        $this->assertMatchesRegularExpression('/escapeHtml\(\s*payload\.date/', $html);
        $this->assertMatchesRegularExpression('/escapeHtml\(\s*payload\.weekday/', $html);
        $this->assertMatchesRegularExpression('/if\s*\(\s*onlineFeeRow\b/', $html);

        // 2. XSS escaping in Appointments, Care Plans, and Invoices views
        $xssPet = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => '<script>alert("pet-xss")</script>',
            'species' => 'Cat',
            'breed' => '<b>Persian</b>',
            'age_months' => 12,
            'gender' => 'Male',
            'weight_kg' => 3.50,
        ]);

        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $xssPet->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Sudden Illness',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => '<script>alert("sym-xss")</script>',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        $appt = Appointment::latest('id')->firstOrFail();
        $appt->update([
            'status' => 'completed',
            'rating' => 5,
            'review_text' => '<script>alert("rev-xss")</script>',
            'reviewed_at' => now(),
        ]);

        $record = MedicalRecord::create([
            'appointment_id' => $appt->id,
            'pet_id' => $xssPet->id,
            'vet_id' => $vetUser->id,
            'recorded_weight_kg' => 3.50,
            'soap_subjective' => 'Subj',
            'soap_objective' => 'Obj',
            'soap_assessment' => '<script>alert("assess-xss")</script>',
            'soap_plan' => 'Plan',
            'rx_items' => [],
            'care_plan_days' => 2,
            'care_plan_diet' => '<script>alert("diet-xss")</script>',
            'care_plan_red_flags' => ['<script>alert("flag-xss")</script>'],
            'vet_signed_at' => now(),
        ]);
        $record->syncCarePlanTasks([
            ['id' => null, 'time_of_day' => 'Morning', 'task_text' => '<script>alert("task-xss")</script>'],
        ]);

        $invoice = $appt->invoice;

        $this->actingAs($ownerA)
            ->get('/owner/appointments')
            ->assertOk()
            ->assertDontSee('<script>alert("pet-xss")</script>', false)
            ->assertDontSee('<script>alert("rev-xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;pet-xss&quot;)&lt;/script&gt;', false);

        $this->actingAs($ownerA)
            ->get('/owner/care-plans')
            ->assertOk()
            ->assertDontSee('<script>alert("task-xss")</script>', false)
            ->assertDontSee('<script>alert("assess-xss")</script>', false)
            ->assertDontSee('<script>alert("diet-xss")</script>', false)
            ->assertDontSee('<script>alert("flag-xss")</script>', false);

        // 3. InvoiceController IDOR checks
        $this->post('/logout');
        $this->get('/invoices/'.$invoice->id)->assertRedirect('/login');
        $this->actingAs($ownerB)->get('/invoices/'.$invoice->id)->assertForbidden();
        $this->actingAs($otherVet)->get('/invoices/'.$invoice->id)->assertForbidden();
        $this->actingAs($ownerA)->get('/invoices/999999')->assertNotFound();

        foreach ([$ownerA, $vetUser, $admin] as $viewer) {
            $this->actingAs($viewer)
                ->get('/invoices/'.$invoice->id)
                ->assertOk()
                ->assertDontSee('<script>alert("pet-xss")</script>', false)
                ->assertSee($invoice->invoice_no);
        }
    }

    public function test_booking_store_handles_concurrent_duplicate_promo_redemption_race_without_500_or_dangling_records(): void
    {
        extract($this->seedBookingEnvironment(slotsPerWindow: 5));

        $priorAppt = Appointment::create([
            'booking_code' => 'PS-PRIOR1',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Prior confirmed appointment',
            'status' => 'confirmed',
        ]);

        PromoCode::create([
            'code' => 'RACE50',
            'discount_type' => 'flat',
            'discount_value' => 50,
            'max_uses' => 5,
            'is_active' => true,
        ]);

        // Simulate a concurrent worker inserting a (promo_code_id, user_id) redemption
        // after rejectionReasonForUser() passes and immediately before PromoCodeRedemption::create() runs.
        $injected = false;
        PromoCodeRedemption::creating(function (PromoCodeRedemption $model) use (&$injected, $priorAppt): void {
            if ($injected) {
                return;
            }
            $injected = true;
            DB::table('promo_code_redemptions')->insert([
                'promo_code_id' => $model->promo_code_id,
                'user_id' => $model->user_id,
                'appointment_id' => $priorAppt->id,
                'discount_amount' => $model->discount_amount,
                'created_at' => now(),
            ]);
        });

        try {
            $response = $this->actingAs($ownerA)
                ->post('/owner/book/'.$vet->id, [
                    'pet_id' => $cat->id,
                    'consult_mode' => 'clinic',
                    'visit_reason' => 'Sudden Illness',
                    'appointment_date' => '2026-12-17',
                    'time_window' => 'Morning (10AM-1PM)',
                    'symptoms' => 'Concurrent promo race test',
                    'promo_code' => 'RACE50',
                    'payment_method' => 'bKash',
                    'policy_ack' => '1',
                ]);

            $response->assertRedirect();
            $response->assertSessionHasErrors('promo_code');
        } finally {
            PromoCodeRedemption::flushEventListeners();
        }

        // Transaction rolled back cleanly: only the prior appointment exists, zero new appointments or invoices
        $this->assertTrue($injected);
        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseMissing('appointments', ['appointment_date' => '2026-12-17']);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('promo_code_redemptions', 0);
    }
}
