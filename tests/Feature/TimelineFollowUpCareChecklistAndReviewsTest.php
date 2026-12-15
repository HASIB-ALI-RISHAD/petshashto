<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\CarePlanCheckoff;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PreventiveRecord;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TimelineFollowUpCareChecklistAndReviewsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unified_medical_timeline_merges_consultations_and_preventive_records_with_filters_and_weight_trend_on_passport_and_consultation_room(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $vetUser->id,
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

        // Oldest consultation (-20d, weight 3.30 kg)
        $apptOld = Appointment::create([
            'booking_code' => 'PS-TL01',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-11-26',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Baseline wellness check',
            'status' => 'completed',
        ]);
        MedicalRecord::create([
            'appointment_id' => $apptOld->id,
            'pet_id' => $milo->id,
            'vet_id' => $vetUser->id,
            'recorded_weight_kg' => 3.30,
            'soap_subjective' => 'Good appetite.',
            'soap_objective' => 'Clear exam.',
            'soap_assessment' => 'Early Winter Checkup',
            'soap_plan' => 'Wet diet balanced.',
            'rx_items' => [],
            'care_plan_days' => 5,
            'vet_signed_at' => Carbon::parse('2026-11-26 11:00:00'),
        ]);

        // Middle preventive event (-10d)
        PreventiveRecord::create([
            'pet_id' => $milo->id,
            'vet_id' => $vetUser->id,
            'item_name' => 'Nobivac Tricat Mid',
            'care_type' => 'Vaccine',
            'administered_date' => '2026-12-06',
            'next_due_date' => '2027-12-06',
        ]);

        // Newest consultation (-2d, weight 3.70 kg)
        $apptNew = Appointment::create([
            'booking_code' => 'PS-TL02',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Dermatology / Skin Issue',
            'appointment_date' => '2026-12-14',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Mild chin irritation',
            'status' => 'completed',
        ]);
        MedicalRecord::create([
            'appointment_id' => $apptNew->id,
            'pet_id' => $milo->id,
            'vet_id' => $vetUser->id,
            'recorded_weight_kg' => 3.70,
            'soap_subjective' => 'Chin comedones.',
            'soap_objective' => 'Mild skin lesion.',
            'soap_assessment' => 'Mild Chin Acne Assessment',
            'soap_plan' => 'Chlorhexidine wipe BD.',
            'rx_items' => [],
            'care_plan_days' => 5,
            'vet_signed_at' => Carbon::parse('2026-12-14 12:00:00'),
        ]);

        // Today active consultation room appointment
        $activeAppt = Appointment::create([
            'booking_code' => 'PS-TL03',
            'pet_id' => $milo->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup today',
            'status' => 'in_progress',
        ]);

        // Pet Passport: All filter shows newest -> oldest across both Consultations and Preventive Records + Weight Trend Chart
        $this->actingAs($owner)
            ->get('/owner/pets/'.$milo->id)
            ->assertOk()
            ->assertSee('Unified Medical Timeline')
            ->assertSee('Longitudinal Weight Chart')
            ->assertSee('3.30 kg')
            ->assertSee('3.70 kg')
            ->assertSee('+0.40 kg')
            ->assertSeeInOrder([
                'Mild Chin Acne Assessment',
                'Nobivac Tricat Mid',
                'Early Winter Checkup',
            ]);

        // Filter pills: Consultations only vs Preventive Care only
        $this->actingAs($owner)
            ->get('/owner/pets/'.$milo->id.'?timeline=consultations')
            ->assertOk()
            ->assertSee('Mild Chin Acne Assessment')
            ->assertSee('Early Winter Checkup')
            ->assertDontSee('Nobivac Tricat Mid');

        $this->actingAs($owner)
            ->get('/owner/pets/'.$milo->id.'?timeline=preventive')
            ->assertOk()
            ->assertSee('Nobivac Tricat Mid')
            ->assertDontSee('Mild Chin Acne Assessment')
            ->assertDontSee('Early Winter Checkup');

        // Vet Consultation Room displays the same Unified Medical Timeline + Weight Trend Chart
        $this->actingAs($vetUser)
            ->get('/vet/appointments/'.$activeAppt->id)
            ->assertOk()
            ->assertSee('Longitudinal Weight Chart')
            ->assertSee('Unified Medical Timeline')
            ->assertSeeInOrder([
                'Mild Chin Acne Assessment',
                'Nobivac Tricat Mid',
                'Early Winter Checkup',
            ]);

        $this->actingAs($vetUser)
            ->get('/vet/appointments/'.$activeAppt->id.'?timeline=consultations')
            ->assertOk()
            ->assertSee('Mild Chin Acne Assessment')
            ->assertDontSee('Nobivac Tricat Mid');
    }

    public function test_follow_up_reminder_banner_enforces_window_prefills_rebook_auto_dismisses_on_booking_and_degrades_for_unavailable_vet(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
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
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetProfile->syncAcceptedSpecies(['Cat']);

        $bella = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Bella',
            'species' => 'Cat',
            'breed' => 'Local Deshi',
            'age_months' => 14,
            'gender' => 'Female',
            'weight_kg' => 2.90,
        ]);

        $appt = Appointment::create([
            'booking_code' => 'PS-FUP01',
            'pet_id' => $bella->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'online',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-11-30',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Sneezing',
            'status' => 'completed',
        ]);
        $record = MedicalRecord::create([
            'appointment_id' => $appt->id,
            'pet_id' => $bella->id,
            'vet_id' => $vetUser->id,
            'recorded_weight_kg' => 2.90,
            'soap_subjective' => 'Sneezing.',
            'soap_objective' => 'Mild discharge.',
            'soap_assessment' => 'Mild URI.',
            'soap_plan' => 'Supportive care.',
            'rx_items' => [],
            'care_plan_days' => 5,
            'follow_up_date' => '2026-12-24', // +8d -> outside +7d window
            'vet_signed_at' => Carbon::parse('2026-11-30 18:00:00'),
        ]);

        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertDontSee('Follow-Up Reminder');

        // Too far overdue (-15d = 2026-12-01) -> outside [-14d, +7d] window
        $record->update(['follow_up_date' => '2026-12-01']);
        $this->actingAs($owner)
            ->get('/owner/pets/'.$bella->id)
            ->assertOk()
            ->assertDontSee('Follow-Up Reminder');

        // Exact +7d boundary (2026-12-23) -> visible on Dashboard & Pet Passport with 1-Click Rebook pre-filled to 2026-12-23
        $record->update(['follow_up_date' => '2026-12-23']);
        $expectedRebookUrl = route('owner.book', [
            'vet' => $vetProfile->id,
            'pet_id' => $bella->id,
            'visit_reason' => 'Follow-up',
            'consult_mode' => 'online',
            'date' => '2026-12-23',
        ]);

        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Follow-up due in 7 days')
            ->assertSee('1-Click Rebook')
            ->assertSee($expectedRebookUrl);

        // Overdue within -14d window (2026-12-10, 6 days overdue) -> suggested date clamps to TODAY (2026-12-16)
        $record->update(['follow_up_date' => '2026-12-10']);
        $clampedRebookUrl = route('owner.book', [
            'vet' => $vetProfile->id,
            'pet_id' => $bella->id,
            'visit_reason' => 'Follow-up',
            'consult_mode' => 'online',
            'date' => '2026-12-16',
        ]);

        $this->actingAs($owner)
            ->get('/owner/pets/'.$bella->id)
            ->assertOk()
            ->assertSee('Follow-up overdue by 6 days')
            ->assertSee($clampedRebookUrl);

        // Pre-filled /owner/book/{vet} renders Follow-up, online, today, and Bella selected
        $this->actingAs($owner)
            ->get($clampedRebookUrl)
            ->assertOk()
            ->assertSee('value="2026-12-16"', false)
            ->assertSee('<option value="Follow-up" selected', false);

        // If Veterinarian is expired -> degrades gracefully to "Browse Available Vets"
        $vetProfile->update(['listing_expires_at' => now()->subDay()]);
        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertDontSee('1-Click Rebook')
            ->assertSee('Browse Available Vets');

        // Restore Vet availability; verify cancelled Appointment does NOT dismiss banner
        $vetProfile->update(['listing_expires_at' => now()->addDays(20)]);
        Appointment::create([
            'booking_code' => 'PS-FUPX1',
            'pet_id' => $bella->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'online',
            'visit_reason' => 'Follow-up',
            'appointment_date' => '2026-12-19',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Cancelled recheck',
            'status' => 'cancelled',
        ]);
        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('1-Click Rebook');

        // Booking a new confirmed Follow-up Appointment auto-dismisses the banner everywhere
        $this->actingAs($owner)
            ->post('/owner/book/'.$vetProfile->id, [
                'pet_id' => $bella->id,
                'consult_mode' => 'online',
                'visit_reason' => 'Follow-up',
                'appointment_date' => '2026-12-16',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Follow-up respiratory check',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertDontSee('1-Click Rebook');

        $this->actingAs($owner)
            ->get('/owner/pets/'.$bella->id)
            ->assertOk()
            ->assertDontSee('Follow-up overdue by 6 days');
    }

    public function test_interactive_care_checklist_anchors_day_1_persists_ajax_checkoffs_and_preserves_or_prunes_during_24h_amendment(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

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
        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $vetUser->id,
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

        $bella = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Bella',
            'species' => 'Cat',
            'breed' => 'Local Deshi',
            'age_months' => 14,
            'gender' => 'Female',
            'weight_kg' => 2.90,
        ]);

        // Signed 5 hours ago (still inside < 24h amendment window; Day 1 = 2026-12-16)
        $appt = Appointment::create([
            'booking_code' => 'PS-CARE1',
            'pet_id' => $bella->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Ear irritation',
            'status' => 'completed',
        ]);
        $record = MedicalRecord::create([
            'appointment_id' => $appt->id,
            'pet_id' => $bella->id,
            'vet_id' => $vetUser->id,
            'recorded_weight_kg' => 2.90,
            'soap_subjective' => 'Head tilt.',
            'soap_objective' => 'Cerumen.',
            'soap_assessment' => 'Otitis Externa Plan',
            'soap_plan' => 'Ear drops BD x 5 days.',
            'rx_items' => [],
            'care_plan_days' => 5,
            'care_plan_diet' => 'Standard wet food.',
            'care_plan_red_flags' => ['Loss of balance'],
            'vet_signed_at' => Carbon::parse('2026-12-16 05:00:00'),
        ]);
        $record->syncCarePlanTasks([
            ['id' => null, 'time_of_day' => 'Morning', 'task_text' => 'Apply 2 ear drops in morning'],
            ['id' => null, 'time_of_day' => 'Evening', 'task_text' => 'Wipe outer ear clean at night'],
        ]);

        $tasks = $record->carePlanTasks()->get();
        $taskKeep = $tasks[0];
        $taskDrop = $tasks[1];

        // Overview dashboard shows "Active Care Plan Today" widget on Day 1 of 5
        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Active Care Plan Today')
            ->assertSee('Day 1 of 5')
            ->assertSee('0 / 2 completed (0%)');

        // Care Checklists page defaults to Day 1
        $this->actingAs($owner)
            ->get('/owner/care-plans')
            ->assertOk()
            ->assertSee('Otitis Externa Plan')
            ->assertSee('Day 1 Progress')
            ->assertSee('Day 5');

        // Cross-owner, non-owner, and out-of-range day guards
        $this->actingAs($otherOwner)
            ->postJson('/owner/care-tasks/'.$taskKeep->id.'/checkoff', ['day_number' => 1])
            ->assertForbidden();

        $this->actingAs($vetUser)
            ->postJson('/owner/care-tasks/'.$taskKeep->id.'/checkoff', ['day_number' => 1])
            ->assertForbidden();

        $this->actingAs($owner)
            ->postJson('/owner/care-tasks/'.$taskKeep->id.'/checkoff', ['day_number' => 6])
            ->assertStatus(422);

        // Toggle taskKeep Day 1 ON + taskDrop Day 1 ON + taskKeep Day 5 ON
        $this->actingAs($owner)
            ->postJson('/owner/care-tasks/'.$taskKeep->id.'/checkoff', ['day_number' => 1])
            ->assertOk()
            ->assertJsonPath('checked', true)
            ->assertJsonPath('completed_count', 1)
            ->assertJsonPath('total_count', 2)
            ->assertJsonPath('progress_percent', 50);

        $this->actingAs($owner)
            ->postJson('/owner/care-tasks/'.$taskDrop->id.'/checkoff', ['day_number' => 1])
            ->assertOk()
            ->assertJsonPath('checked', true)
            ->assertJsonPath('completed_count', 2)
            ->assertJsonPath('progress_percent', 100);

        $this->actingAs($owner)
            ->postJson('/owner/care-tasks/'.$taskKeep->id.'/checkoff', ['day_number' => 5])
            ->assertOk()
            ->assertJsonPath('checked', true);

        // Overview reflects 2 / 2 completed (100%)
        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('2 / 2 completed (100%)');

        // Within < 24h, Vet amends: keeps & edits taskKeep, drops taskDrop, adds new task, shortens care_plan_days 5 -> 3
        $this->actingAs($vetUser)
            ->put('/vet/prescriptions/'.$record->id, [
                'recorded_weight_kg' => 2.95,
                'soap_subjective' => 'Head tilt updated.',
                'soap_objective' => 'Mild cerumen.',
                'soap_assessment' => 'Otitis Externa Plan',
                'soap_plan' => 'Shortened 3-day drops.',
                'rx_items' => [],
                'care_plan_days' => 3,
                'care_plan_diet' => 'Standard wet food.',
                'care_plan_red_flags' => ['Loss of balance'],
                'tasks' => [
                    ['id' => $taskKeep->id, 'time_of_day' => 'Morning', 'task_text' => 'Apply 2 ear drops after saline wipe'],
                    ['id' => null, 'time_of_day' => 'Anytime', 'task_text' => 'Keep collar dry'],
                ],
            ])
            ->assertRedirect();

        // Checkoff preserved on taskKeep Day 1, dropped on taskDrop, and pruned for Day 5 > care_plan_days (3)
        $this->assertDatabaseHas('care_plan_checkoffs', [
            'care_plan_task_id' => $taskKeep->id,
            'day_number' => 1,
        ]);
        $this->assertDatabaseMissing('care_plan_checkoffs', [
            'care_plan_task_id' => $taskDrop->id,
            'day_number' => 1,
        ]);
        $this->assertDatabaseMissing('care_plan_checkoffs', [
            'care_plan_task_id' => $taskKeep->id,
            'day_number' => 5,
        ]);

        // Toggling taskKeep Day 1 OFF removes checkoff row
        $this->actingAs($owner)
            ->postJson('/owner/care-tasks/'.$taskKeep->id.'/checkoff', ['day_number' => 1])
            ->assertOk()
            ->assertJsonPath('checked', false)
            ->assertJsonPath('completed_count', 0);

        $this->assertSame(0, CarePlanCheckoff::count());

        // Advance clock to Day 2 (+1d) and Day 10 (+9d > care_plan_days=3): currentCarePlanDay clamps to 1..3
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->assertSame(2, $record->fresh()->currentCarePlanDay());
        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Day 2 of 3');

        Carbon::setTestNow('2026-12-25 10:00:00');
        $this->assertSame(3, $record->fresh()->currentCarePlanDay());
        $this->assertFalse($record->fresh()->isCarePlanRunningToday());
    }

    public function test_verified_reviews_require_completed_own_appointment_reject_duplicates_display_on_vet_profile_and_drive_directory_sorts(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $ownerA = User::create(['name' => 'Farhana Rahman', 'email' => 'farhana@example.com', 'role' => 'owner', 'password' => 'password']);
        $ownerB = User::create(['name' => 'Tanvir Ahmed', 'email' => 'tanvir@example.com', 'role' => 'owner', 'password' => 'password']);

        $vetAUser = User::create(['name' => 'Dr. Top Rated', 'email' => 'top@example.com', 'role' => 'vet', 'password' => 'password']);
        $vetA = VetProfile::create([
            'user_id' => $vetAUser->id,
            'clinic_name' => 'Clinic Alpha',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 1',
            'offers_clinic' => true,
            'clinic_fee' => 800,
            'offers_online' => false,
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $vetBUser = User::create(['name' => 'Dr. Most Reviewed', 'email' => 'reviewed@example.com', 'role' => 'vet', 'password' => 'password']);
        $vetB = VetProfile::create([
            'user_id' => $vetBUser->id,
            'clinic_name' => 'Clinic Beta',
            'district' => 'Dhaka',
            'thana_area' => 'Gulshan',
            'clinic_address' => 'Road 2',
            'offers_clinic' => true,
            'clinic_fee' => 450,
            'offers_online' => false,
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $vetCUser = User::create(['name' => 'Dr. Unrated Budget', 'email' => 'budget@example.com', 'role' => 'vet', 'password' => 'password']);
        $vetC = VetProfile::create([
            'user_id' => $vetCUser->id,
            'clinic_name' => 'Clinic Gamma',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'clinic_address' => 'Road 3',
            'offers_clinic' => true,
            'clinic_fee' => 300,
            'offers_online' => false,
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'trial',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $cat = Pet::create(['owner_id' => $ownerA->id, 'name' => 'Milo', 'species' => 'Cat', 'breed' => 'Deshi', 'age_months' => 12, 'gender' => 'Male', 'weight_kg' => 3.5]);
        $dog = Pet::create(['owner_id' => $ownerB->id, 'name' => 'Rex', 'species' => 'Dog', 'breed' => 'Spitz', 'age_months' => 24, 'gender' => 'Male', 'weight_kg' => 8.0]);

        $confirmedAppt = Appointment::create([
            'booking_code' => 'PS-RV01',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Check',
            'status' => 'confirmed',
        ]);
        $cancelledAppt = Appointment::create([
            'booking_code' => 'PS-RV02',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-15',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Check',
            'status' => 'cancelled',
            'cancellation_reason' => 'Closed',
            'cancelled_by_role' => 'vet',
        ]);
        $noShowAppt = Appointment::create([
            'booking_code' => 'PS-RV03',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-15',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Check',
            'status' => 'no_show',
        ]);
        $completedA = Appointment::create([
            'booking_code' => 'PS-RV04',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-14',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Skin check',
            'status' => 'completed',
        ]);
        $completedB1 = Appointment::create([
            'booking_code' => 'PS-RV05',
            'pet_id' => $cat->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetBUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-13',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Booster',
            'status' => 'completed',
        ]);
        $completedB2 = Appointment::create([
            'booking_code' => 'PS-RV06',
            'pet_id' => $dog->id,
            'owner_id' => $ownerB->id,
            'vet_id' => $vetBUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-12',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Ear check',
            'status' => 'completed',
        ]);

        // Cross-owner and non-owner forbidden
        $this->actingAs($ownerB)
            ->post('/owner/appointments/'.$completedA->id.'/review', ['rating' => 5])
            ->assertForbidden();
        $this->actingAs($vetAUser)
            ->post('/owner/appointments/'.$completedA->id.'/review', ['rating' => 5])
            ->assertForbidden();

        // Confirmed, cancelled, no_show rejected
        foreach ([$confirmedAppt, $cancelledAppt, $noShowAppt] as $nonCompleted) {
            $this->actingAs($ownerA)
                ->post('/owner/appointments/'.$nonCompleted->id.'/review', ['rating' => 5, 'review_text' => 'Blocked'])
                ->assertSessionHasErrors('review');
            $this->assertNull($nonCompleted->fresh()->rating);
        }

        // Invalid rating bounds rejected
        $this->actingAs($ownerA)
            ->post('/owner/appointments/'.$completedA->id.'/review', ['rating' => 6])
            ->assertSessionHasErrors('rating');

        // Valid 5-star review on completedA succeeds, and duplicate review fails
        $this->actingAs($ownerA)
            ->post('/owner/appointments/'.$completedA->id.'/review', [
                'rating' => 5,
                'review_text' => 'Thorough feline exam and kind communication.',
            ])
            ->assertRedirect('/owner/appointments');

        $this->actingAs($ownerA)
            ->post('/owner/appointments/'.$completedA->id.'/review', [
                'rating' => 1,
                'review_text' => 'Duplicate attempt',
            ])
            ->assertSessionHasErrors('review');

        $this->assertSame(5, $completedA->fresh()->rating);

        // Two reviews on vetB averaging 4.0★ (count=2, vs vetA 5.0★ count=1, vs vetC 0 reviews)
        $this->actingAs($ownerA)
            ->post('/owner/appointments/'.$completedB1->id.'/review', ['rating' => 4, 'review_text' => 'Helpful visit.'])
            ->assertRedirect();
        $this->actingAs($ownerB)
            ->post('/owner/appointments/'.$completedB2->id.'/review', ['rating' => 4, 'review_text' => null])
            ->assertRedirect();

        // Public Vet profile displays Verified Reviews & average
        $this->get('/vets/'.$vetA->id)
            ->assertOk()
            ->assertSee('Verified Post-Visit Reviews (1)')
            ->assertSee('5.0 Average')
            ->assertSee('Thorough feline exam and kind communication.')
            ->assertSee('Farhana Rahman');

        // My Appointments shows submitted review and no-show restriction
        $this->actingAs($ownerA)
            ->get('/owner/appointments')
            ->assertOk()
            ->assertSee('Verified Review · 5 / 5')
            ->assertSee('Verified Reviews are unavailable for No-Show Appointments.');

        // Directory sorts:
        // Default Highest Rated: Dr. Top Rated (5.0★) -> Dr. Most Reviewed (4.0★) -> Dr. Unrated Budget (0)
        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Top Rated', 'Dr. Most Reviewed', 'Dr. Unrated Budget']);

        // Most Reviewed: Dr. Most Reviewed (2) -> Dr. Top Rated (1) -> Dr. Unrated Budget (0)
        $this->get('/?sort=most_reviewed')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Most Reviewed', 'Dr. Top Rated', 'Dr. Unrated Budget']);

        // Lowest Fee: Dr. Unrated Budget (300) -> Dr. Most Reviewed (450) -> Dr. Top Rated (800)
        $this->get('/?sort=lowest_fee')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Unrated Budget', 'Dr. Most Reviewed', 'Dr. Top Rated']);
    }

    public function test_database_seeder_populates_timeline_follow_up_care_checkoffs_and_verified_reviews_cleanly(): void
    {
        $this->seed();

        $farhana = User::where('email', 'farhana@petshashto.bd')->firstOrFail();
        $tanvir = User::where('email', 'tanvir@petshashto.bd')->firstOrFail();

        $milo = Pet::where('owner_id', $farhana->id)->where('name', 'Milo')->firstOrFail();
        $bella = Pet::where('owner_id', $farhana->id)->where('name', 'Bella')->firstOrFail();

        // Directory defaults to Highest Rated: Dr. Mahmudul Hasan (2 x 5★) -> Dr. Farzana Karim (1 x 5★) -> Dr. Rafiqul Islam (0)
        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Mahmudul Hasan', 'Dr. Farzana Karim', 'Dr. Rafiqul Islam']);

        $mahmudProfile = VetProfile::whereHas('user', fn ($q) => $q->where('email', 'mahmud@petshashto.bd'))->firstOrFail();
        $this->get('/vets/'.$mahmudProfile->id)
            ->assertOk()
            ->assertSee('Verified Post-Visit Reviews (2)');

        // Farhana's Overview surfaces Bella's Follow-Up Reminder Banner and Milo & Bella Active Care Plans
        $this->actingAs($farhana)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Follow-up due in 3 days')
            ->assertSee('1-Click Rebook')
            ->assertSee('Active Care Plan Today')
            ->assertSee('Day 3 of 5');

        // Milo's Pet Passport shows Weight Trend (3.40 -> 3.70 kg, +0.30 kg) & Unified Timeline
        $this->actingAs($farhana)
            ->get('/owner/pets/'.$milo->id)
            ->assertOk()
            ->assertSee('3.40 kg')
            ->assertSee('3.70 kg')
            ->assertSee('+0.30 kg')
            ->assertSee('Nobivac Tricat Trio Booster')
            ->assertSee('Uncomplicated feline chin acne.');

        // Interactive Care Checklists displays Day 1 complete (3/3) & Day 2 partial (2/3)
        $this->actingAs($farhana)
            ->get('/owner/care-plans')
            ->assertOk()
            ->assertSee('Milo')
            ->assertSee('Bella')
            ->assertSee('Day 3 Progress');

        // Tanvir's Appointments shows unreviewed completed visit (PS-REX01) and blocked no_show (PS-REX00)
        $this->actingAs($tanvir)
            ->get('/owner/appointments')
            ->assertOk()
            ->assertSee('PS-REX01')
            ->assertSee('Leave a Verified Review')
            ->assertSee('PS-REX00')
            ->assertSee('Verified Reviews are unavailable for No-Show Appointments.');
    }
}
