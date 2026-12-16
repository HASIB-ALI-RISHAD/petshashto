<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PromoCode;
use App\Models\PromoCodeRedemption;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class VetConsultationAndRxTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_vet_patient_queue_displays_kpis_orders_by_triage_urgency_and_allows_expired_vets_to_manage_preexisting_appointments(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $vetUserA = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vetProfileA = VetProfile::create([
            'user_id' => $vetUserA->id,
            'degree' => 'DVM (BAU)',
            'specialty' => 'Small Animal Medicine',
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 2,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $vetUserB = User::create([
            'name' => 'Dr. Nusrat Jahan',
            'email' => 'nusrat@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $vetUserB->id,
            'clinic_name' => 'Khulshi Vet Clinic',
            'district' => 'Chattogram',
            'thana_area' => 'Khulshi',
            'clinic_address' => 'South Khulshi Road 2',
            'offers_clinic' => true,
            'clinic_fee' => 550,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->subDays(5),
        ]);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $milo = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
            'allergies' => 'Penicillin',
        ]);

        // Today ROUTINE confirmed (counts towards today's slots)
        Appointment::create([
            'booking_code' => 'PS-ROUT01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Routine vaccine check',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        // Today CRITICAL confirmed (counts towards today's slots, should sort first)
        Appointment::create([
            'booking_code' => 'PS-CRIT01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Difficulty breathing and repeated vomiting',
            'triage_level' => 'CRITICAL',
            'status' => 'confirmed',
        ]);

        // Tomorrow URGENT confirmed (does NOT count towards today's slots; sorts between CRITICAL and ROUTINE)
        Appointment::create([
            'booking_code' => 'PS-URGT01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Ear scratching and mild fever',
            'triage_level' => 'URGENT',
            'status' => 'confirmed',
        ]);

        // Past completed Consultation -> vet_fee 600 counts in Gross Consultation Fees
        $completedAppt = Appointment::create([
            'booking_code' => 'PS-COMP01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-14',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Past wellness visit',
            'triage_level' => 'ROUTINE',
            'status' => 'completed',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-COMP01',
            'appointment_id' => $completedAppt->id,
            'booking_deposit' => 100,
            'promo_discount' => 0,
            'vet_fee' => 600,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 600,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);
        MedicalRecord::create([
            'appointment_id' => $completedAppt->id,
            'pet_id' => $milo->id,
            'vet_id' => $vetUserA->id,
            'recorded_weight_kg' => 3.70,
            'soap_subjective' => 'Healthy appetite.',
            'soap_objective' => 'Normal vitals.',
            'soap_assessment' => 'Healthy.',
            'soap_plan' => 'Continue diet.',
            'rx_items' => [],
            'care_plan_days' => 5,
            'vet_signed_at' => now()->subDays(2),
        ]);

        // Cancelled refunded appointment -> vet_fee 700 must NOT count in Gross Consultation Fees
        $cancelledAppt = Appointment::create([
            'booking_code' => 'PS-CANC01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-13',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Cancelled slot',
            'triage_level' => 'ROUTINE',
            'status' => 'cancelled',
            'cancellation_reason' => 'Clinic maintenance',
            'cancelled_by_role' => 'vet',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-CANC01',
            'appointment_id' => $cancelledAppt->id,
            'booking_deposit' => 100,
            'promo_discount' => 0,
            'vet_fee' => 700,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 700,
            'payment_method' => 'bKash',
            'payment_status' => 'refunded',
            'refunded_at' => now()->subDays(3),
        ]);

        // Vet A Dashboard checks: 2 / 4 today's slots, 1 completed, ৳600 gross fee (0% commission), Active, urgency order
        $this->actingAs($vetUserA)
            ->get('/vet/dashboard')
            ->assertOk()
            ->assertSee('2 / 4')
            ->assertSee('৳600')
            ->assertSee('0% Platform Commission')
            ->assertSee('Active')
            ->assertSeeInOrder(['PS-CRIT01', 'PS-URGT01', 'PS-ROUT01']);

        // Pre-existing confirmed Appointment for expired Vet B remains fully accessible
        $expiredAppt = Appointment::create([
            'booking_code' => 'PS-EXPR01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserB->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Pre-expiry booking check',
            'triage_level' => 'URGENT',
            'status' => 'confirmed',
        ]);

        $this->actingAs($vetUserB)
            ->get('/vet/dashboard')
            ->assertOk()
            ->assertSee('Expired')
            ->assertSee('PS-EXPR01');

        $this->actingAs($vetUserB)
            ->get('/vet/appointments/'.$expiredAppt->id)
            ->assertOk()
            ->assertSee('Milo')
            ->assertSee('Penicillin')
            ->assertSee('PS-EXPR01');

        // Cross-vet and non-vet access forbidden
        $this->actingAs($vetUserA)->get('/vet/appointments/'.$expiredAppt->id)->assertForbidden();
        $this->actingAs($owner)->get('/vet/appointments/'.$expiredAppt->id)->assertForbidden();
    }

    public function test_vet_appointment_lifecycle_enforces_start_reschedule_capacity_cancel_refund_promo_release_and_no_show_date_guard(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $vetUserA = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vetProfileA = VetProfile::create([
            'user_id' => $vetUserA->id,
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 1,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetProfileA->syncAcceptedSpecies(['Cat']);

        $vetUserB = User::create([
            'name' => 'Dr. Farzana Karim',
            'email' => 'farzana@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $milo = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
        ]);

        $apptA = Appointment::create([
            'booking_code' => 'PS-LIFE1',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Ear irritation',
            'triage_level' => 'URGENT',
            'status' => 'confirmed',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-LIFE1',
            'appointment_id' => $apptA->id,
            'booking_deposit' => 100,
            'promo_discount' => 0,
            'vet_fee' => 600,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 600,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        // Cross-vet guards on all lifecycle endpoints
        $this->actingAs($vetUserB)->post('/vet/appointments/'.$apptA->id.'/start')->assertForbidden();
        $this->actingAs($vetUserB)->post('/vet/appointments/'.$apptA->id.'/reschedule', [
            'appointment_date' => '2026-12-17',
            'time_window' => 'Evening (5PM-9PM)',
        ])->assertForbidden();
        $this->actingAs($vetUserB)->post('/vet/appointments/'.$apptA->id.'/cancel', [
            'cancellation_reason' => 'Unauthorized',
        ])->assertForbidden();
        $this->actingAs($vetUserB)->post('/vet/appointments/'.$apptA->id.'/no-show')->assertForbidden();

        // 1. Start Consultation: confirmed -> in_progress
        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$apptA->id.'/start')
            ->assertRedirect('/vet/appointments/'.$apptA->id);

        $this->assertSame('in_progress', $apptA->fresh()->status);

        // 2. Reschedule: fill 2026-12-17 Morning slot, verify closed Friday (12-18) & full window fail, open Evening succeeds
        Appointment::create([
            'booking_code' => 'PS-BLOCK1',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Takes sole Morning slot',
            'status' => 'confirmed',
        ]);

        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$apptA->id.'/reschedule', [
                'appointment_date' => '2026-12-18',
                'time_window' => 'Morning (10AM-1PM)',
            ])
            ->assertSessionHasErrors('appointment_date');

        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$apptA->id.'/reschedule', [
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
            ])
            ->assertSessionHasErrors('time_window');

        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$apptA->id.'/reschedule', [
                'appointment_date' => '2026-12-17',
                'time_window' => 'Evening (5PM-9PM)',
            ])
            ->assertRedirect();

        $apptA->refresh();
        $this->assertSame('2026-12-17', $apptA->appointment_date->toDateString());
        $this->assertSame('Evening (5PM-9PM)', $apptA->time_window);
        $this->assertSame('paid', $apptA->invoice->payment_status);
        $this->assertSame(100, $apptA->invoice->online_paid_amount);

        // 3. Cancel & Refund requires cancellation_reason, refunds invoice, AND releases Promo Code redemption
        $paws50 = PromoCode::create([
            'code' => 'PAWS50',
            'discount_type' => 'flat',
            'discount_value' => 50,
            'max_uses' => 10,
            'is_active' => true,
        ]);

        // Confirm owner cannot reuse PAWS50 before cancellation
        $promoAppt = Appointment::create([
            'booking_code' => 'PS-PRMO2',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUserA->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-19',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup with promo',
            'status' => 'confirmed',
        ]);
        $promoInvoice = Invoice::create([
            'invoice_no' => 'INV-PRMO2',
            'appointment_id' => $promoAppt->id,
            'booking_deposit' => 100,
            'promo_code_id' => $paws50->id,
            'promo_code_snapshot' => 'PAWS50',
            'promo_discount' => 50,
            'vet_fee' => 600,
            'online_paid_amount' => 50,
            'due_at_visit_amount' => 600,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);
        PromoCodeRedemption::create([
            'promo_code_id' => $paws50->id,
            'user_id' => $owner->id,
            'appointment_id' => $promoAppt->id,
            'discount_amount' => 50,
            'created_at' => now(),
        ]);

        $this->actingAs($owner)
            ->postJson('/owner/promo/validate', ['code' => 'PAWS50'])
            ->assertStatus(422);

        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$promoAppt->id.'/cancel', ['cancellation_reason' => ''])
            ->assertSessionHasErrors('cancellation_reason');

        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$promoAppt->id.'/cancel', [
                'cancellation_reason' => 'Emergency clinic closure',
            ])
            ->assertRedirect('/vet/dashboard');

        $promoAppt->refresh();
        $promoInvoice->refresh();
        $this->assertSame('cancelled', $promoAppt->status);
        $this->assertSame('vet', $promoAppt->cancelled_by_role);
        $this->assertSame('Emergency clinic closure', $promoAppt->cancellation_reason);
        $this->assertSame('refunded', $promoInvoice->payment_status);
        $this->assertNotNull($promoInvoice->refunded_at);
        $this->assertSame('PAWS50', $promoInvoice->promo_code_snapshot);
        $this->assertDatabaseMissing('promo_code_redemptions', ['appointment_id' => $promoAppt->id]);

        // Pet Parent's promo eligibility is restored after Vet cancellation
        $this->actingAs($owner)
            ->postJson('/owner/promo/validate', ['code' => 'PAWS50'])
            ->assertOk()
            ->assertJsonPath('valid', true);

        // 4. Mark No-Show rejected before appointment_date, succeeds on/after appointment_date while retaining deposit
        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$apptA->id.'/no-show')
            ->assertSessionHasErrors('appointment_date');
        $this->assertSame('in_progress', $apptA->fresh()->status);

        Carbon::setTestNow('2026-12-17 20:00:00');
        $this->actingAs($vetUserA)
            ->post('/vet/appointments/'.$apptA->id.'/no-show')
            ->assertRedirect('/vet/dashboard');

        $apptA->refresh();
        $this->assertSame('no_show', $apptA->status);
        $this->assertSame('paid', $apptA->invoice->payment_status);
    }

    public function test_vet_completes_consultations_with_zero_medication_rows_or_full_manual_rx_care_plan_weight_update_and_optional_preventive_record(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $vetUser->id,
            'degree' => 'DVM (BAU), MS in Medicine',
            'specialty' => 'Feline & Small Animal Medicine',
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $milo = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
            'allergies' => 'Penicillin',
        ]);

        $apptWellness = Appointment::create([
            'booking_code' => 'PS-WELL1',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Vaccination / Booster',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Annual rabies booster checkup',
            'status' => 'in_progress',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-WELL1',
            'appointment_id' => $apptWellness->id,
            'booking_deposit' => 100,
            'vet_fee' => 600,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 600,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        $apptClinical = Appointment::create([
            'booking_code' => 'PS-CLIN2',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Mild gastritis and dehydration',
            'status' => 'in_progress',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-CLIN2',
            'appointment_id' => $apptClinical->id,
            'booking_deposit' => 100,
            'vet_fee' => 600,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 600,
            'payment_method' => 'Nagad',
            'payment_status' => 'paid',
        ]);

        // Consultation Room renders manual Rx & Care Plan builder
        $this->actingAs($vetUser)
            ->get('/vet/appointments/'.$apptWellness->id)
            ->assertOk()
            ->assertSee('Add Medication')
            ->assertSee('Care Plan');

        // 1. Wellness consultation: 0 medication rows + recorded_weight_kg + Vet-logged Preventive Record
        $resp1 = $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$apptWellness->id.'/complete', [
                'recorded_weight_kg' => 3.95,
                'temperature_c' => 38.4,
                'shorthand_notes' => 'Alert & hydrated pre-vaccine.',
                'soap_subjective' => 'Owner brings Milo for annual rabies booster.',
                'soap_objective' => 'Temp 38.4 C, mucous membranes pink.',
                'soap_assessment' => 'Healthy adult cat cleared for vaccination.',
                'soap_plan' => 'Administered Rabies vaccine SC; monitor site 48h.',
                'safety_warnings' => 'Avoid Penicillin/Amoxicillin beta-lactams.',
                'rx_items' => [
                    ['medicine' => '', 'dosage' => '', 'frequency' => '', 'duration' => '', 'notes' => ''],
                ],
                'care_plan_days' => 3,
                'care_plan_diet' => 'Warm wet food and fresh water.',
                'care_plan_red_flags' => ['Facial swelling or hives', 'Persistent lethargy > 24h'],
                'tasks' => [
                    ['time_of_day' => 'Morning', 'task_text' => 'Check injection site for tenderness'],
                    ['time_of_day' => 'Anytime', 'task_text' => 'Ensure fresh drinking water is available'],
                ],
                'preventive_item_name' => 'Nobivac Rabies',
                'preventive_care_type' => 'Vaccine',
                'preventive_next_due_date' => '2027-12-16',
                'preventive_batch_no' => 'RB-101',
            ]);

        $record1 = MedicalRecord::where('appointment_id', $apptWellness->id)->firstOrFail();
        $resp1->assertRedirect('/prescriptions/'.$record1->id);

        $this->assertSame('completed', $apptWellness->fresh()->status);
        $this->assertSame([], $record1->rx_items);
        $this->assertNotNull($record1->vet_signed_at);
        $this->assertNull($record1->amended_at);
        $this->assertSame(3, $record1->care_plan_days);
        $this->assertCount(2, $record1->carePlanTasks);
        $this->assertSame('3.95', (string) $milo->fresh()->weight_kg);

        // Preventive Record created with vet_id = Auth::id() -> Pet Parent cannot delete it (403)
        $this->assertDatabaseHas('preventive_records', [
            'pet_id' => $milo->id,
            'vet_id' => $vetUser->id,
            'item_name' => 'Nobivac Rabies',
            'care_type' => 'Vaccine',
            'batch_no' => 'RB-101',
        ]);
        $vetPrev = $milo->preventiveRecords()->where('vet_id', $vetUser->id)->firstOrFail();
        $this->actingAs($owner)->delete('/owner/preventive-records/'.$vetPrev->id)->assertForbidden();

        // 2. Non-blank Rx row without Medicine Name is rejected
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$apptClinical->id.'/complete', [
                'soap_subjective' => 'Vomiting.',
                'soap_objective' => 'Mild tenderness.',
                'soap_assessment' => 'Gastritis.',
                'soap_plan' => 'Antiemetic.',
                'rx_items' => [
                    ['medicine' => '', 'dosage' => '2 mg', 'frequency' => 'Twice daily (BD)', 'duration' => '3 days', 'notes' => 'After meal'],
                ],
                'care_plan_days' => 5,
            ])
            ->assertSessionHasErrors('rx_items.0.medicine');

        // 3. Full 2-row 5-field Manual Rx + 3-task Care Plan + follow_up_date completes cleanly
        $resp2 = $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$apptClinical->id.'/complete', [
                'recorded_weight_kg' => 3.90,
                'temperature_c' => 38.9,
                'soap_subjective' => '2 episodes of bilious vomiting since morning.',
                'soap_objective' => 'Mild epigastric discomfort, 5% dehydration.',
                'soap_assessment' => 'Acute gastritis (rule out hairball).',
                'soap_plan' => 'Supportive antiemetic + gastroprotectant.',
                'safety_warnings' => 'Do not administer human Paracetamol/Napa or Penicillin.',
                'rx_items' => [
                    [
                        'medicine' => 'Ondansetron Syrup',
                        'dosage' => '0.5 ml PO',
                        'frequency' => 'Twice daily (BD)',
                        'duration' => '3 days',
                        'notes' => '15 min before meal',
                    ],
                    [
                        'medicine' => 'ORS Vet Electrolyte',
                        'dosage' => '10 ml/hr',
                        'frequency' => 'As needed (PRN)',
                        'duration' => '2 days',
                        'notes' => 'Small syringe sips',
                    ],
                ],
                'care_plan_days' => 5,
                'care_plan_diet' => 'Boiled chicken breast puree in small 2-hourly meals.',
                'care_plan_red_flags' => ['Blood in stool or vomit', 'Zero urination for 24h'],
                'tasks' => [
                    ['time_of_day' => 'Morning', 'task_text' => 'Give Ondansetron Syrup 15 min before breakfast'],
                    ['time_of_day' => 'Evening', 'task_text' => 'Serve second dose and offer warm broth'],
                    ['time_of_day' => 'Anytime', 'task_text' => 'Monitor litter box output'],
                ],
                'follow_up_date' => '2026-12-23',
            ]);

        $record2 = MedicalRecord::where('appointment_id', $apptClinical->id)->firstOrFail();
        $resp2->assertRedirect('/prescriptions/'.$record2->id);
        $this->assertCount(2, $record2->rx_items);
        $this->assertSame('Ondansetron Syrup', $record2->rx_items[0]['medicine']);
        $this->assertSame('15 min before meal', $record2->rx_items[0]['notes']);
        $this->assertCount(3, $record2->carePlanTasks);
        $this->assertSame('2026-12-23', $record2->follow_up_date->toDateString());

        // KPI dashboard reflects 2 Completed Consultations & ৳1,200 Gross Consultation Fees (0% commission)
        $this->actingAs($vetUser)
            ->get('/vet/dashboard')
            ->assertOk()
            ->assertSee('৳1,200');
    }

    public function test_24_hour_amendment_updates_tasks_in_place_locks_after_24_hours_and_printable_prescription_enforces_strict_authorization(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $attendingVetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $attendingVetUser->id,
            'degree' => 'DVM (BAU), MS in Medicine',
            'specialty' => 'Feline Medicine',
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $otherVetUser = User::create([
            'name' => 'Dr. Farzana Karim',
            'email' => 'farzana@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $otherOwner = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $milo = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
        ]);

        $appt = Appointment::create([
            'booking_code' => 'PS-AMND1',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $attendingVetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Ear mite suspicion',
            'status' => 'in_progress',
        ]);

        $this->actingAs($attendingVetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'recorded_weight_kg' => 3.75,
                'soap_subjective' => 'Head shaking.',
                'soap_objective' => 'Dark cerumen in left ear.',
                'soap_assessment' => 'Mild otitis externa.',
                'soap_plan' => 'Topical ear drops.',
                'rx_items' => [
                    ['medicine' => 'Oridermyl Ear Gel', 'dosage' => '2 drops', 'frequency' => 'Once daily (OD)', 'duration' => '7 days', 'notes' => 'Clean ear first'],
                ],
                'care_plan_days' => 5,
                'care_plan_diet' => 'Standard kibble.',
                'care_plan_red_flags' => ['Head tilt or balance loss'],
                'tasks' => [
                    ['time_of_day' => 'Morning', 'task_text' => 'Clean outer ear canal gently'],
                    ['time_of_day' => 'Anytime', 'task_text' => 'Keep indoor dry'],
                ],
            ])
            ->assertRedirect();

        $record = MedicalRecord::where('appointment_id', $appt->id)->firstOrFail();
        $taskKeep = $record->carePlanTasks()->where('time_of_day', 'Morning')->firstOrFail();
        $taskDrop = $record->carePlanTasks()->where('time_of_day', 'Anytime')->firstOrFail();

        // Advance +23h: still within 24h amendment window
        Carbon::setTestNow('2026-12-17 09:00:00');

        // Another vet cannot amend
        $this->actingAs($otherVetUser)
            ->put('/vet/prescriptions/'.$record->id, [
                'soap_subjective' => 'Hack',
                'soap_objective' => 'Hack',
                'soap_assessment' => 'Hack',
                'soap_plan' => 'Hack',
                'care_plan_days' => 5,
            ])
            ->assertForbidden();

        // Consultation room shows open amendment window
        $this->actingAs($attendingVetUser)
            ->get('/vet/appointments/'.$appt->id)
            ->assertOk()
            ->assertSee('24-Hour Amendment Window Open');

        // Attending Vet amends SOAP, Rx, updates kept task in place, drops second task, adds Evening task
        $this->actingAs($attendingVetUser)
            ->put('/vet/prescriptions/'.$record->id, [
                'recorded_weight_kg' => 3.80,
                'soap_subjective' => 'Head shaking & left ear pruritus.',
                'soap_objective' => 'Dark cerumen confirmed microscopic negative.',
                'soap_assessment' => 'Bacterial otitis externa.',
                'soap_plan' => 'Topical ear drops + daily clean.',
                'rx_items' => [
                    ['medicine' => 'Oridermyl Ear Gel', 'dosage' => '3 drops', 'frequency' => 'Twice daily (BD)', 'duration' => '7 days', 'notes' => 'Clean ear before morning dose'],
                ],
                'care_plan_days' => 6,
                'care_plan_diet' => 'High-protein wet food.',
                'care_plan_red_flags' => ['Head tilt or balance loss'],
                'tasks' => [
                    ['id' => $taskKeep->id, 'time_of_day' => 'Morning', 'task_text' => 'Clean outer ear canal and apply 3 drops'],
                    ['time_of_day' => 'Evening', 'task_text' => 'Apply evening Oridermyl dose'],
                ],
            ])
            ->assertRedirect('/prescriptions/'.$record->id);

        $record->refresh();
        $this->assertNotNull($record->amended_at);
        $this->assertSame('Bacterial otitis externa.', $record->soap_assessment);
        $this->assertSame('3 drops', $record->rx_items[0]['dosage']);
        $this->assertSame(6, $record->care_plan_days);

        // Kept task kept its exact ID while dropped task was removed
        $this->assertDatabaseHas('care_plan_tasks', [
            'id' => $taskKeep->id,
            'task_text' => 'Clean outer ear canal and apply 3 drops',
        ]);
        $this->assertDatabaseMissing('care_plan_tasks', ['id' => $taskDrop->id]);
        $this->assertCount(2, $record->carePlanTasks()->get());

        // Advance past 24h boundary (+24h 1m): amendments now forbidden (403 even on empty/invalid payload) and room locks read-only
        Carbon::setTestNow('2026-12-17 10:01:00');
        $this->actingAs($attendingVetUser)
            ->put('/vet/prescriptions/'.$record->id, [])
            ->assertForbidden();

        $this->actingAs($attendingVetUser)
            ->put('/vet/prescriptions/'.$record->id, [
                'soap_subjective' => 'Late edit',
                'soap_objective' => 'Late edit',
                'soap_assessment' => 'Late edit',
                'soap_plan' => 'Late edit',
                'care_plan_days' => 5,
            ])
            ->assertForbidden();

        $this->actingAs($attendingVetUser)
            ->get('/vet/appointments/'.$appt->id)
            ->assertOk()
            ->assertSee('Locked Read-Only');

        // Printable Digital Rx authorization & clean Variant B print output
        $this->post('/logout');
        $this->get('/prescriptions/'.$record->id)->assertRedirect('/login');
        $this->actingAs($otherOwner)->get('/prescriptions/'.$record->id)->assertForbidden();
        $this->actingAs($otherVetUser)->get('/prescriptions/'.$record->id)->assertForbidden();

        foreach ([$owner, $attendingVetUser, $admin] as $authorizedUser) {
            $this->actingAs($authorizedUser)
                ->get('/prescriptions/'.$record->id)
                ->assertOk()
                ->assertSee('DVM (BAU), MS in Medicine')
                ->assertSee('Road 9/A, Dhanmondi')
                ->assertSee('Amended')
                ->assertSee('Oridermyl Ear Gel')
                ->assertSee('Bacterial otitis externa.')
                ->assertSee('Clean outer ear canal and apply 3 drops')
                ->assertSee('no-print')
                ->assertDontSee('BVC')
                ->assertDontSee('chamber');
        }

        // Pet Parent's Appointments list links directly to printable Digital Rx
        $this->actingAs($owner)
            ->get('/owner/appointments')
            ->assertOk()
            ->assertSee('/prescriptions/'.$record->id);
    }

    public function test_database_seeder_populates_completed_consultations_amendable_record_and_vet_queue_cleanly(): void
    {
        $this->seed();

        $mahmudUser = User::where('email', 'mahmud@petshashto.bd')->firstOrFail();
        $farhana = User::where('email', 'farhana@petshashto.bd')->firstOrFail();
        $bella = Pet::where('owner_id', $farhana->id)->where('name', 'Bella')->firstOrFail();

        $bellaCompleted = Appointment::where('pet_id', $bella->id)->where('status', 'completed')->firstOrFail();
        $bellaRecord = $bellaCompleted->medicalRecord;
        $this->assertNotNull($bellaRecord);
        $this->assertTrue($bellaRecord->isAmendable());

        $this->actingAs($mahmudUser)
            ->get('/vet/dashboard')
            ->assertOk()
            ->assertSee('PS-MILO01')
            ->assertSee('PS-REX03');

        $this->actingAs($mahmudUser)
            ->get('/vet/appointments/'.$bellaCompleted->id)
            ->assertOk()
            ->assertSee('24-Hour Amendment Window Open');

        $this->actingAs($farhana)
            ->get('/prescriptions/'.$bellaRecord->id)
            ->assertOk()
            ->assertSee('Bella');
    }
}
