<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\CarePlanCheckoff;
use App\Models\CarePlanTask;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QaM3VetConsultationRxAndListingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{
     *     vetUser: User,
     *     vetProfile: VetProfile,
     *     otherVetUser: User,
     *     owner: User,
     *     otherOwner: User,
     *     admin: User,
     *     pet: Pet
     * }
     */
    private function createFixtures(): array
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vetProfile = VetProfile::create([
            'user_id' => $vetUser->id,
            'degree' => 'DVM (BAU)',
            'specialty' => 'Small Animal Medicine',
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'offers_online' => true,
            'online_fee' => 450,
            'offers_home_visit' => false,
            'home_visit_fee' => 1200,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 2,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetProfile->syncAcceptedSpecies(['Cat', 'Dog']);

        $otherVetUser = User::create([
            'name' => 'Dr. Farzana Karim',
            'email' => 'farzana.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $otherVetUser->id,
            'clinic_name' => 'Banani Vet Point',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'clinic_address' => 'Road 11, Banani',
            'offers_clinic' => true,
            'clinic_fee' => 500,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 2,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(15),
        ]);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $otherOwner = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin.qa@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $pet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
            'allergies' => 'Penicillin',
        ]);

        return compact('vetUser', 'vetProfile', 'otherVetUser', 'owner', 'otherOwner', 'admin', 'pet');
    }

    private function baseSettingsPayload(array $overrides = []): array
    {
        return array_merge([
            'degree' => 'DVM, MS',
            'specialty' => 'Small Animal Medicine',
            'bio' => 'Clinical practice bio.',
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_clinic' => '1',
            'clinic_fee' => 600,
            'offers_online' => '0',
            'online_fee' => 450,
            'offers_home_visit' => '0',
            'home_visit_fee' => 1200,
            'accepted_species' => ['Cat', 'Dog'],
            'clinic_services' => ['Wellness Exam'],
            'available_days' => ['Sat', 'Sun', 'Mon'],
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 3,
        ], $overrides);
    }

    public function test_vet_settings_rejects_mismatched_thana_for_district(): void
    {
        extract($this->createFixtures());

        // Mismatched thana_area for district MUST be rejected (e.g. Dhaka + Khulshi from Chattogram, or bogus area)
        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload([
                'district' => 'Dhaka',
                'thana_area' => 'Khulshi',
            ]))
            ->assertSessionHasErrors('thana_area');

        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload([
                'district' => 'Dhaka',
                'thana_area' => 'UnknownThana',
            ]))
            ->assertSessionHasErrors('thana_area');
    }

    public function test_vet_settings_enforces_boundaries_deduplicates_schedule_and_preserves_appointment_snapshots(): void
    {
        extract($this->createFixtures());

        // Non-vet roles blocked
        $this->actingAs($owner)->get('/vet/settings')->assertForbidden();
        $this->actingAs($owner)->put('/vet/settings', $this->baseSettingsPayload())->assertForbidden();
        $this->actingAs($admin)->put('/vet/settings', $this->baseSettingsPayload())->assertForbidden();

        // Book an existing appointment with old window & fee snapshot
        $bookedAppt = Appointment::create([
            'booking_code' => 'PS-SNAP1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Annual checkup',
            'status' => 'confirmed',
        ]);
        $bookedInvoice = Invoice::create([
            'invoice_no' => 'INV-SNAP1',
            'appointment_id' => $bookedAppt->id,
            'booking_deposit' => 100,
            'vet_fee' => 600,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 600,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        // All 3 care modes disabled rejected
        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload([
                'offers_clinic' => '0',
                'offers_online' => '0',
                'offers_home_visit' => '0',
            ]))
            ->assertSessionHasErrors('offers_clinic');

        // slots_per_window bounds (1..15)
        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload(['slots_per_window' => 0]))
            ->assertSessionHasErrors('slots_per_window');
        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload(['slots_per_window' => 16]))
            ->assertSessionHasErrors('slots_per_window');

        // Invalid working day & empty windows rejected
        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload(['available_days' => ['Funday']]))
            ->assertSessionHasErrors('available_days.0');
        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload(['available_windows' => ['   ']]))
            ->assertSessionHasErrors('available_windows.0');

        // Valid update with duplicate days/windows deduplicates cleanly & preserves existing appointment/invoice snapshots
        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload([
                'district' => 'Chattogram',
                'thana_area' => 'Khulshi',
                'clinic_fee' => 950,
                'available_days' => ['Sat', 'Sat', 'Thu'],
                'available_windows' => ['Afternoon (2PM-5PM)', 'Afternoon (2PM-5PM)'],
                'slots_per_window' => 15,
            ]))
            ->assertRedirect(route('vet.settings'));

        $vetProfile->refresh();
        $this->assertSame('Chattogram', $vetProfile->district);
        $this->assertSame('Khulshi', $vetProfile->thana_area);
        $this->assertSame(15, (int) $vetProfile->slots_per_window);
        $this->assertSame(['Afternoon (2PM-5PM)'], $vetProfile->timeWindowsList());
        $this->assertSame(['Sat', 'Thu'], $vetProfile->workingDaysList());

        // Existing appointment time_window & invoice vet_fee snapshots untouched
        $this->assertSame('Morning (10AM-1PM)', $bookedAppt->fresh()->time_window);
        $this->assertSame(600, (int) $bookedInvoice->fresh()->vet_fee);
    }

    public function test_vet_listing_renewal_stacks_concurrent_cycles_handles_exact_expiry_and_suspended_vet(): void
    {
        extract($this->createFixtures());

        // Start with exact expiry = now() -> must count as Expired (not Active/Trial) and start fresh from now()
        $vetProfile->update([
            'listing_plan_type' => 'trial',
            'listing_expires_at' => now(),
            'is_suspended' => true,
        ]);

        $this->assertSame('Expired', $vetProfile->listingPlanStatus());
        $this->assertSame('Suspended', $vetProfile->listingStatus());
        $this->assertFalse($vetProfile->isAcceptingBookings());

        // Invalid payment methods rejected
        foreach (['Admin Grant', 'Promo Waived', 'Cash'] as $badMethod) {
            $this->actingAs($vetUser)
                ->post('/vet/listing/renew', ['payment_method' => $badMethod])
                ->assertSessionHasErrors('payment_method');
        }
        $this->assertDatabaseCount('vet_listing_payments', 0);

        // Suspended vet can view listing page and renew 3 times sequentially without losing any 30-day cycle
        $this->actingAs($vetUser)
            ->get('/vet/listing')
            ->assertOk()
            ->assertSee('Moderation Notice');

        $this->actingAs($vetUser)->post('/vet/listing/renew', ['payment_method' => 'bKash'])->assertRedirect(route('vet.listing'));
        $this->actingAs($vetUser)->post('/vet/listing/renew', ['payment_method' => 'Nagad'])->assertRedirect(route('vet.listing'));
        $this->actingAs($vetUser)->post('/vet/listing/renew', ['payment_method' => 'Card'])->assertRedirect(route('vet.listing'));

        $vetProfile->refresh();
        $this->assertSame('paid', $vetProfile->listing_plan_type);
        $this->assertSame('Active', $vetProfile->listingPlanStatus());
        // Remains suspended -> hidden from bookings despite paid Active plan
        $this->assertSame('Suspended', $vetProfile->listingStatus());
        $this->assertFalse($vetProfile->isAcceptingBookings());
        // 3 * 30 = +90 days from 2026-12-16 10:00:00 => 2027-03-16 10:00:00
        $this->assertSame('2027-03-16 10:00:00', $vetProfile->listing_expires_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('vet_listing_payments', 3);

        $payments = $vetProfile->listingPayments()->reorder('id', 'asc')->get();
        $this->assertSame('2026-12-16 10:00:00', $payments[0]->period_starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-15 10:00:00', $payments[0]->period_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-15 10:00:00', $payments[1]->period_starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-14 10:00:00', $payments[1]->period_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-14 10:00:00', $payments[2]->period_starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-16 10:00:00', $payments[2]->period_ends_at->format('Y-m-d H:i:s'));
    }

    public function test_vet_appointment_lifecycle_invalid_dates_terminal_transitions_and_self_slot_reschedule(): void
    {
        extract($this->createFixtures());

        $vetProfile->update(['slots_per_window' => 1]);

        $appt = Appointment::create([
            'booking_code' => 'PS-EDGE1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Mild fever',
            'status' => 'confirmed',
        ]);
        $invoice = Invoice::create([
            'invoice_no' => 'INV-EDGE1',
            'appointment_id' => $appt->id,
            'booking_deposit' => 100,
            'vet_fee' => 600,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 600,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        // Invalid calendar dates (e.g. 2026-02-30, 2026-13-01) must fail validation cleanly (never 500)
        foreach (['2026-02-30', '2026-13-01', '2026-12-15', '2027-01-16'] as $badDate) {
            $this->actingAs($vetUser)
                ->post('/vet/appointments/'.$appt->id.'/reschedule', [
                    'appointment_date' => $badDate,
                    'time_window' => 'Morning (10AM-1PM)',
                ])
                ->assertSessionHasErrors('appointment_date');
        }

        // Unconfigured time window fails cleanly
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/reschedule', [
                'appointment_date' => '2026-12-17',
                'time_window' => 'Midnight (12AM-2AM)',
            ])
            ->assertSessionHasErrors('time_window');

        // Rescheduling into own held single-capacity slot (excludeAppointmentId) succeeds cleanly
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/reschedule', [
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
            ])
            ->assertRedirect();

        // Cancel once refunds invoice; repeated cancel/start/reschedule/no-show on cancelled appointment do not mutate or crash
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/cancel', ['cancellation_reason' => 'Clinic power outage'])
            ->assertRedirect(route('vet.dashboard'));

        $firstRefundedAt = $invoice->fresh()->refunded_at;
        $this->assertSame('cancelled', $appt->fresh()->status);

        Carbon::setTestNow('2026-12-17 12:00:00');

        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/cancel', ['cancellation_reason' => 'Second cancel attempt'])
            ->assertRedirect(route('vet.dashboard'))
            ->assertSessionHas('error');
        $this->assertSame($firstRefundedAt->format('Y-m-d H:i:s'), $invoice->fresh()->refunded_at->format('Y-m-d H:i:s'));

        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/start')
            ->assertRedirect(route('vet.dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/no-show')
            ->assertRedirect(route('vet.dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/reschedule', [
                'appointment_date' => '2026-12-19',
                'time_window' => 'Morning (10AM-1PM)',
            ])
            ->assertSessionHasErrors('appointment_date');

        // Completing a cancelled appointment must fail cleanly with 0 medical records created
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'soap_subjective' => 'S',
                'soap_objective' => 'O',
                'soap_assessment' => 'A',
                'soap_plan' => 'P',
                'care_plan_days' => 5,
            ])
            ->assertRedirect(route('vet.appointments.show', $appt))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('medical_records', 0);
    }

    public function test_consultation_complete_rejects_past_preventive_next_due_date(): void
    {
        extract($this->createFixtures());

        $appt = Appointment::create([
            'booking_code' => 'PS-PREV1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Vaccination / Booster',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Annual booster',
            'status' => 'confirmed',
        ]);

        // Past preventive_next_due_date on a newly administered vaccine MUST be rejected
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'soap_subjective' => 'Healthy cat.',
                'soap_objective' => 'Temp 38.3 C.',
                'soap_assessment' => 'Cleared for booster.',
                'soap_plan' => 'Administered Rabies.',
                'care_plan_days' => 3,
                'preventive_item_name' => 'Nobivac Rabies',
                'preventive_care_type' => 'Vaccine',
                'preventive_next_due_date' => '2026-12-01',
            ])
            ->assertSessionHasErrors('preventive_next_due_date');
        $this->assertDatabaseCount('medical_records', 0);
        $this->assertDatabaseCount('preventive_records', 0);
    }

    public function test_consultation_complete_and_amend_handle_null_optional_arrays_without_500(): void
    {
        extract($this->createFixtures());

        $appt = Appointment::create([
            'booking_code' => 'PS-NULL1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Vaccination / Booster',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Annual booster',
            'status' => 'confirmed',
        ]);

        // Explicit null for nullable|array fields (rx_items, tasks, care_plan_red_flags) must NOT throw HTTP 500 TypeError
        $resp = $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'soap_subjective' => 'Healthy cat.',
                'soap_objective' => 'Temp 38.3 C.',
                'soap_assessment' => 'Cleared for booster.',
                'soap_plan' => 'Administered Rabies.',
                'rx_items' => null,
                'care_plan_days' => 3,
                'care_plan_red_flags' => null,
                'tasks' => null,
            ]);

        $resp->assertStatus(302);
        $record = MedicalRecord::where('appointment_id', $appt->id)->firstOrFail();
        $resp->assertRedirect('/prescriptions/'.$record->id);

        // Same null-array resilience on amend()
        $this->actingAs($vetUser)
            ->put('/vet/prescriptions/'.$record->id, [
                'soap_subjective' => 'Amended S',
                'soap_objective' => 'Amended O',
                'soap_assessment' => 'Amended A',
                'soap_plan' => 'Amended P',
                'rx_items' => null,
                'care_plan_days' => 3,
                'care_plan_red_flags' => null,
                'tasks' => null,
            ])
            ->assertRedirect('/prescriptions/'.$record->id);
    }

    public function test_consultation_complete_handles_duplicate_submit_and_preserves_weight_when_omitted(): void
    {
        extract($this->createFixtures());

        $appt = Appointment::create([
            'booking_code' => 'PS-COMPX1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Vaccination / Booster',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Annual booster',
            'status' => 'confirmed',
        ]);

        $resp = $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'soap_subjective' => 'Healthy cat.',
                'soap_objective' => 'Temp 38.3 C.',
                'soap_assessment' => 'Cleared for booster.',
                'soap_plan' => 'Administered Rabies.',
                'care_plan_days' => 3,
                'preventive_item_name' => 'Nobivac Rabies',
                'preventive_care_type' => 'Vaccine',
                'preventive_next_due_date' => '2027-12-16',
            ]);

        $record = MedicalRecord::where('appointment_id', $appt->id)->firstOrFail();
        $resp->assertRedirect('/prescriptions/'.$record->id);
        $this->assertSame('completed', $appt->fresh()->status);
        $this->assertSame([], $record->rx_items);
        $this->assertSame([], $record->care_plan_red_flags);
        $this->assertCount(0, $record->carePlanTasks);
        // Weight was omitted -> pet's original weight preserved
        $this->assertSame('3.70', (string) $pet->fresh()->weight_kg);

        // Duplicate/double-submit on already-completed appointment must NOT crash with UNIQUE violation (500)
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'soap_subjective' => 'Duplicate submit',
                'soap_objective' => 'O',
                'soap_assessment' => 'A',
                'soap_plan' => 'P',
                'care_plan_days' => 3,
            ])
            ->assertRedirect(route('vet.appointments.show', $appt))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('medical_records', 1);
    }

    public function test_amend_exact_24h_boundary_checkoff_pruning_foreign_task_tampering_and_latest_weight_guard(): void
    {
        extract($this->createFixtures());

        // Older consultation record + foreign record with its own task
        $olderAppt = Appointment::create([
            'booking_code' => 'PS-OLD1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Visit 1',
            'status' => 'in_progress',
        ]);
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$olderAppt->id.'/complete', [
                'recorded_weight_kg' => 3.60,
                'soap_subjective' => 'S1',
                'soap_objective' => 'O1',
                'soap_assessment' => 'A1',
                'soap_plan' => 'P1',
                'care_plan_days' => 5,
                'tasks' => [
                    ['time_of_day' => 'Morning', 'task_text' => 'Older task keep me'],
                ],
            ])
            ->assertRedirect();

        $olderRecord = MedicalRecord::where('appointment_id', $olderAppt->id)->firstOrFail();
        $olderTask = $olderRecord->carePlanTasks()->firstOrFail();

        // Add checkoffs on Day 1, Day 2, Day 4, Day 5
        foreach ([1, 2, 4, 5] as $day) {
            CarePlanCheckoff::create([
                'care_plan_task_id' => $olderTask->id,
                'day_number' => $day,
                'completed_at' => now(),
            ]);
        }

        // Foreign pet + appointment + medical record + task (to test foreign task.id injection)
        $otherPet = Pet::create([
            'owner_id' => $otherOwner->id,
            'name' => 'Simba',
            'species' => 'Cat',
            'breed' => 'Local',
            'age_months' => 12,
            'gender' => 'Male',
            'weight_kg' => 4.10,
        ]);
        $foreignAppt = Appointment::create([
            'booking_code' => 'PS-FORN1',
            'pet_id' => $otherPet->id,
            'owner_id' => $otherOwner->id,
            'vet_id' => $otherVetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Cough',
            'status' => 'completed',
        ]);
        $foreignRecord = MedicalRecord::create([
            'appointment_id' => $foreignAppt->id,
            'pet_id' => $otherPet->id,
            'vet_id' => $otherVetUser->id,
            'soap_subjective' => 'FS',
            'soap_objective' => 'FO',
            'soap_assessment' => 'FA',
            'soap_plan' => 'FP',
            'rx_items' => [],
            'care_plan_days' => 5,
            'vet_signed_at' => now(),
        ]);
        $foreignTask = CarePlanTask::create([
            'medical_record_id' => $foreignRecord->id,
            'time_of_day' => 'Morning',
            'task_text' => 'Foreign task untouched',
            'sort_order' => 0,
        ]);

        // Newer consultation for Milo that updates pet weight to 4.20 kg
        Carbon::setTestNow('2026-12-16 10:15:00');
        $newerAppt = Appointment::create([
            'booking_code' => 'PS-NEW1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Follow-up',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Recheck',
            'status' => 'in_progress',
        ]);
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$newerAppt->id.'/complete', [
                'recorded_weight_kg' => 4.20,
                'soap_subjective' => 'S2',
                'soap_objective' => 'O2',
                'soap_assessment' => 'A2',
                'soap_plan' => 'P2',
                'care_plan_days' => 3,
            ])
            ->assertRedirect();
        $this->assertSame('4.20', (string) $pet->fresh()->weight_kg);

        // At EXACTLY +24h 0m 0s from olderRecord->vet_signed_at (2026-12-17 10:00:00), amendment is STILL allowed
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->assertTrue($olderRecord->isAmendable());

        // Amend olderRecord: shrink care_plan_days 5 -> 2 (prunes Day 4 & Day 5 checkoffs, keeps Day 1 & 2),
        // inject foreign task.id (must NOT touch foreignTask), and pass recorded_weight_kg = 3.10 (must NOT overwrite newer 4.20 on Pet!)
        $this->actingAs($vetUser)
            ->put('/vet/prescriptions/'.$olderRecord->id, [
                'recorded_weight_kg' => 3.10,
                'soap_subjective' => 'S1 amended',
                'soap_objective' => 'O1 amended',
                'soap_assessment' => 'A1 amended',
                'soap_plan' => 'P1 amended',
                'rx_items' => [],
                'care_plan_days' => 2,
                'care_plan_red_flags' => [],
                'tasks' => [
                    ['id' => $olderTask->id, 'time_of_day' => 'Morning', 'task_text' => 'Older task updated'],
                    ['id' => $foreignTask->id, 'time_of_day' => 'Evening', 'task_text' => 'Hijack attempt'],
                ],
            ])
            ->assertRedirect('/prescriptions/'.$olderRecord->id);

        // Checkoffs > 2 pruned while <= 2 preserved
        $this->assertDatabaseHas('care_plan_checkoffs', ['care_plan_task_id' => $olderTask->id, 'day_number' => 1]);
        $this->assertDatabaseHas('care_plan_checkoffs', ['care_plan_task_id' => $olderTask->id, 'day_number' => 2]);
        $this->assertDatabaseMissing('care_plan_checkoffs', ['care_plan_task_id' => $olderTask->id, 'day_number' => 4]);
        $this->assertDatabaseMissing('care_plan_checkoffs', ['care_plan_task_id' => $olderTask->id, 'day_number' => 5]);

        // Foreign task untouched and owned by foreignRecord
        $foreignTask->refresh();
        $this->assertSame($foreignRecord->id, $foreignTask->medical_record_id);
        $this->assertSame('Foreign task untouched', $foreignTask->task_text);

        // Pet weight stayed at newer record's 4.20 kg
        $this->assertSame('4.20', (string) $pet->fresh()->weight_kg);

        // 1 second past 24h (2026-12-17 10:00:01) -> 403 Forbidden
        Carbon::setTestNow('2026-12-17 10:00:01');
        $this->assertFalse($olderRecord->fresh()->isAmendable());
        $this->actingAs($vetUser)
            ->put('/vet/prescriptions/'.$olderRecord->id, [
                'soap_subjective' => 'Too late',
                'soap_objective' => 'Too late',
                'soap_assessment' => 'Too late',
                'soap_plan' => 'Too late',
                'care_plan_days' => 2,
            ])
            ->assertForbidden();
    }

    public function test_ai_copilot_handles_http_errors_malformed_json_cancelled_appointments_and_xss_escaping_on_rx_and_room(): void
    {
        extract($this->createFixtures());

        $appt = Appointment::create([
            'booking_code' => 'PS-AIXSS1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => '<script>alert("sym")</script> vomiting',
            'status' => 'in_progress',
        ]);

        // Gemini returns 500 error -> falls back gracefully to Clinical Fallback Engine with HTTP 200
        config(['services.gemini.key' => 'test-key']);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => 'server_error'], 500)
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'NOT VALID JSON {']]]]]], 200),
        ]);

        $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', ['shorthand_notes' => 'Mild dehydration'])
            ->assertOk()
            ->assertJsonPath('source', 'fallback')
            ->assertJsonPath('source_label', 'Clinical Fallback Engine');

        // Malformed JSON from Gemini also falls back cleanly
        $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$appt->id.'/ai-soap', ['shorthand_notes' => 'Second attempt'])
            ->assertOk()
            ->assertJsonPath('source', 'fallback');

        // Cancelled appointment rejects AI Copilot with 422
        $cancelledAppt = Appointment::create([
            'booking_code' => 'PS-CANC9',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Cancelled check',
            'status' => 'cancelled',
            'cancellation_reason' => 'Owner unavailable',
        ]);

        $this->actingAs($vetUser)
            ->postJson('/vet/appointments/'.$cancelledAppt->id.'/ai-soap', [])
            ->assertStatus(422);

        // Complete with XSS payload & archive pet afterward -> both Consultation Room and Printable Rx escape XSS & render (Archived) cleanly
        $xss = '<script>alert("xss")</script>';
        $this->actingAs($vetUser)
            ->post('/vet/appointments/'.$appt->id.'/complete', [
                'soap_subjective' => 'Subj '.$xss,
                'soap_objective' => 'Obj '.$xss,
                'soap_assessment' => 'Assess '.$xss,
                'soap_plan' => 'Plan '.$xss,
                'safety_warnings' => 'Warn '.$xss,
                'rx_items' => [
                    ['medicine' => 'Med '.$xss, 'dosage' => '1 ml', 'frequency' => 'Once daily (OD)', 'duration' => '3d', 'notes' => 'Note '.$xss],
                ],
                'care_plan_days' => 3,
                'care_plan_diet' => 'Diet '.$xss,
                'care_plan_red_flags' => ['Flag '.$xss],
                'tasks' => [
                    ['time_of_day' => 'Morning', 'task_text' => 'Task '.$xss],
                ],
            ])
            ->assertRedirect();

        $record = MedicalRecord::where('appointment_id', $appt->id)->firstOrFail();

        // Archive pet
        $pet->delete();

        $this->actingAs($vetUser)
            ->get('/vet/appointments/'.$appt->id)
            ->assertOk()
            ->assertSee('(Archived)')
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertDontSee('<script>alert("sym")</script>', false);

        foreach ([$owner, $vetUser, $admin] as $viewer) {
            $this->actingAs($viewer)
                ->get('/prescriptions/'.$record->id)
                ->assertOk()
                ->assertSee('(Archived)')
                ->assertDontSee('<script>alert("xss")</script>', false);
        }
    }

    public function test_consultation_room_handles_array_timeline_query_param_without_type_error(): void
    {
        extract($this->createFixtures());

        $appt = Appointment::create([
            'booking_code' => 'PS-TIMQ1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup',
            'status' => 'confirmed',
        ]);

        $this->actingAs($vetUser)
            ->get('/vet/appointments/'.$appt->id.'?timeline[]=consultations')
            ->assertOk();
    }

    public function test_vet_settings_handles_array_district_input_with_clean_validation_error(): void
    {
        extract($this->createFixtures());

        $this->actingAs($vetUser)
            ->put('/vet/settings', $this->baseSettingsPayload([
                'district' => ['Dhaka'],
            ]))
            ->assertSessionHasErrors('district');

        $this->actingAs($vetUser)
            ->putJson('/vet/settings', $this->baseSettingsPayload([
                'district' => ['Dhaka'],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('district');
    }
}
