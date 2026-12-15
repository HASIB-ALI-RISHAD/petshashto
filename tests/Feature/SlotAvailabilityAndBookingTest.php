<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SlotAvailabilityAndBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_public_availability_endpoint_enforces_horizon_closed_weekdays_per_window_counts_and_most_available_today_sort(): void
    {
        // Wednesday 2026-12-16
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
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
        ]);

        $busyUser = User::create([
            'name' => 'Dr. Busy',
            'email' => 'busy@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $busyVet = VetProfile::create([
            'user_id' => $busyUser->id,
            'clinic_name' => 'Busy Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 5, Dhanmondi',
            'offers_clinic' => true,
            'clinic_fee' => 500,
            'offers_online' => false,
            'offers_home_visit' => false,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 2,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $busyVet->syncAcceptedSpecies(['Cat']);

        $openUser = User::create([
            'name' => 'Dr. Open',
            'email' => 'open@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $openVet = VetProfile::create([
            'user_id' => $openUser->id,
            'clinic_name' => 'Open Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Gulshan',
            'clinic_address' => 'Road 71, Gulshan',
            'offers_clinic' => true,
            'clinic_fee' => 800,
            'offers_online' => false,
            'offers_home_visit' => false,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $openVet->syncAcceptedSpecies(['Cat']);

        // 4 appointments for Dr. Busy today: 2 active + 1 cancelled in Morning, 1 completed in Evening => 1 slot left today
        Appointment::create([
            'booking_code' => 'PS-TST001',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $busyUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup 1',
            'status' => 'confirmed',
        ]);
        Appointment::create([
            'booking_code' => 'PS-TST002',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $busyUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup 2',
            'status' => 'in_progress',
        ]);
        Appointment::create([
            'booking_code' => 'PS-TST003',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $busyUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Cancelled slot',
            'status' => 'cancelled',
            'cancellation_reason' => 'Vet schedule conflict',
            'cancelled_by_role' => 'vet',
        ]);
        Appointment::create([
            'booking_code' => 'PS-TST004',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $busyUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-16',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Evening visit',
            'status' => 'completed',
        ]);

        // Out-of-range dates rejected with 422
        $this->getJson('/vets/'.$busyVet->id.'/availability?date=2026-12-15')->assertStatus(422);
        $this->getJson('/vets/'.$busyVet->id.'/availability?date=2027-01-16')->assertStatus(422);

        // Exact +30d boundary allowed (2027-01-15 is Fri? Wait: 2026-12-16 Wed + 30d = 2027-01-15 Fri! Wait let's verify!)
        $thirtyDaysOut = now()->addDays(30)->toDateString();
        $this->getJson('/vets/'.$busyVet->id.'/availability?date='.$thirtyDaysOut)
            ->assertOk()
            ->assertJsonPath('date', $thirtyDaysOut);

        // Closed weekday (Friday 2026-12-18)
        $this->getJson('/vets/'.$busyVet->id.'/availability?date=2026-12-18')
            ->assertOk()
            ->assertJsonPath('open_weekday', false)
            ->assertJsonPath('total_remaining', 0)
            ->assertJsonPath('windows.0.remaining', 0)
            ->assertJsonPath('windows.0.is_full', true)
            ->assertJsonPath('windows.1.remaining', 0)
            ->assertJsonPath('windows.1.is_full', true);

        // Live per-window counts for today (2026-12-16)
        $this->getJson('/vets/'.$busyVet->id.'/availability?date=2026-12-16')
            ->assertOk()
            ->assertJsonPath('open_weekday', true)
            ->assertJsonPath('total_remaining', 1)
            ->assertJsonPath('windows.0.window', 'Morning (10AM-1PM)')
            ->assertJsonPath('windows.0.capacity', 2)
            ->assertJsonPath('windows.0.booked', 2)
            ->assertJsonPath('windows.0.remaining', 0)
            ->assertJsonPath('windows.0.is_full', true)
            ->assertJsonPath('windows.1.window', 'Evening (5PM-9PM)')
            ->assertJsonPath('windows.1.capacity', 2)
            ->assertJsonPath('windows.1.booked', 1)
            ->assertJsonPath('windows.1.remaining', 1)
            ->assertJsonPath('windows.1.is_full', false);

        // Directory sorting: lowest_fee vs available_today
        $this->get('/?sort=lowest_fee')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Busy', 'Dr. Open']);

        $this->get('/?sort=available_today')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Open', 'Dr. Busy']);
    }

    public function test_booking_enforces_owner_role_active_vet_active_compatible_pet_policy_checkbox_and_slot_capacity(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $activeVet = VetProfile::create([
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
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 1,
            'is_suspended' => false,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $activeVet->syncAcceptedSpecies(['Cat', 'Dog']);

        $expiredUser = User::create(['name' => 'Dr. Expired', 'email' => 'expired@example.com', 'role' => 'vet', 'password' => 'password']);
        $expiredVet = VetProfile::create([
            'user_id' => $expiredUser->id,
            'clinic_name' => 'Expired Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'clinic_address' => 'Road 11',
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->subDay(),
        ]);
        $expiredVet->syncAcceptedSpecies(['Cat']);

        $suspendedUser = User::create(['name' => 'Dr. Suspended', 'email' => 'susp@example.com', 'role' => 'vet', 'password' => 'password']);
        $suspendedVet = VetProfile::create([
            'user_id' => $suspendedUser->id,
            'clinic_name' => 'Suspended Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Motijheel',
            'clinic_address' => 'Dilkusha',
            'available_windows' => ['Morning (10AM-1PM)'],
            'is_suspended' => true,
            'listing_plan_type' => 'trial',
            'listing_expires_at' => now()->addDays(10),
        ]);
        $suspendedVet->syncAcceptedSpecies(['Cat']);

        $ownerA = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $milo = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
        ]);
        $tweety = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Tweety',
            'species' => 'Bird',
            'breed' => 'Cockatiel',
            'age_months' => 8,
            'gender' => 'Male',
            'weight_kg' => 0.10,
        ]);
        $archivedCat = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'OldCat',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 60,
            'gender' => 'Female',
            'weight_kg' => 3.10,
        ]);
        $archivedCat->delete();

        $ownerB = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $otherCat = Pet::create([
            'owner_id' => $ownerB->id,
            'name' => 'RexCat',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Male',
            'weight_kg' => 3.20,
        ]);

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        // Public profile Sign In to Book redirects back to /owner/book/{vet}
        $this->get('/vets/'.$activeVet->id)
            ->assertOk()
            ->assertSee(urlencode('/owner/book/'.$activeVet->id));

        $this->get('/owner/book/'.$activeVet->id)->assertRedirect('/login');
        $this->post('/login', ['email' => $ownerA->email, 'password' => 'password'])
            ->assertRedirect('/owner/book/'.$activeVet->id);
        $this->post('/logout');

        // Role isolation
        $this->actingAs($vetUser)->get('/owner/book/'.$activeVet->id)->assertForbidden();
        $this->actingAs($admin)->get('/owner/book/'.$activeVet->id)->assertForbidden();
        $this->actingAs($vetUser)->post('/owner/book/'.$activeVet->id, [])->assertForbidden();
        $this->actingAs($admin)->post('/owner/book/'.$activeVet->id, [])->assertForbidden();

        // Expired & suspended Veterinarian blocked
        $this->actingAs($ownerA)->get('/owner/book/'.$expiredVet->id)->assertRedirect(route('vets.show', $expiredVet));
        $this->actingAs($ownerA)->get('/owner/book/'.$suspendedVet->id)->assertRedirect(route('vets.show', $suspendedVet));

        $basePayload = [
            'pet_id' => $milo->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Sneezing and lethargy',
            'payment_method' => 'bKash',
            'policy_ack' => '1',
        ];

        $this->actingAs($ownerA)->post('/owner/book/'.$expiredVet->id, $basePayload)->assertSessionHasErrors();
        $this->actingAs($ownerA)->post('/owner/book/'.$suspendedVet->id, $basePayload)->assertSessionHasErrors();

        // Form renders active pets only (not archived) + species mismatch copy
        $this->actingAs($ownerA)
            ->get('/owner/book/'.$activeVet->id)
            ->assertOk()
            ->assertSee('Milo')
            ->assertSee('Tweety')
            ->assertDontSee('OldCat')
            ->assertSee('Accepted Species');

        // Cross-owner pet rejected with 403
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, array_merge($basePayload, ['pet_id' => $otherCat->id]))
            ->assertForbidden();

        // Archived pet rejected
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, array_merge($basePayload, ['pet_id' => $archivedCat->id]))
            ->assertSessionHasErrors('pet_id');

        // Accepted Species mismatch rejected (Bird on Cat/Dog Vet)
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, array_merge($basePayload, ['pet_id' => $tweety->id]))
            ->assertSessionHasErrors('pet_id');

        // Unoffered Care Mode rejected
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, array_merge($basePayload, ['consult_mode' => 'home']))
            ->assertSessionHasErrors('consult_mode');

        // Closed weekday (Friday) & > 30d horizon rejected
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, array_merge($basePayload, ['appointment_date' => '2026-12-18']))
            ->assertSessionHasErrors('appointment_date');

        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, array_merge($basePayload, ['appointment_date' => '2027-01-20']))
            ->assertSessionHasErrors('appointment_date');

        // Missing policy acknowledgment checkbox rejected
        $noAck = $basePayload;
        unset($noAck['policy_ack']);
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, $noAck)
            ->assertSessionHasErrors('policy_ack');

        $this->assertDatabaseCount('appointments', 0);

        // First valid booking succeeds and consumes the single slot (slots_per_window = 1)
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, $basePayload)
            ->assertRedirect();

        $this->assertDatabaseCount('appointments', 1);

        // Second booking for same date & window is blocked by capacity lock
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$activeVet->id, $basePayload)
            ->assertSessionHasErrors('time_window');

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_checkout_writes_exact_split_invoices_generates_tele_vet_link_and_marks_archived_pets(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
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
            'offers_home_visit' => true,
            'home_visit_fee' => 1400,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vet->syncAcceptedSpecies(['Cat']);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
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
        ]);

        $this->actingAs($owner);

        // 1. In-Clinic checkout (bKash): online = 100, due at visit = 600
        $this->post('/owner/book/'.$vet->id, [
            'pet_id' => $milo->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Mild fever',
            'payment_method' => 'bKash',
            'policy_ack' => '1',
        ])->assertRedirect();

        $clinicAppt = Appointment::where('consult_mode', 'clinic')->firstOrFail();
        $clinicInv = $clinicAppt->invoice;
        $this->assertNull($clinicAppt->online_meeting_link);
        $this->assertSame(100, $clinicInv->booking_deposit);
        $this->assertSame(0, $clinicInv->promo_discount);
        $this->assertSame(600, $clinicInv->vet_fee);
        $this->assertSame(100, $clinicInv->online_paid_amount);
        $this->assertSame(600, $clinicInv->due_at_visit_amount);
        $this->assertSame('bKash', $clinicInv->payment_method);
        $this->assertSame('paid', $clinicInv->payment_status);

        // 2. Home Visit checkout (Card): online = 100, due at visit = 1400
        $this->post('/owner/book/'.$vet->id, [
            'pet_id' => $milo->id,
            'consult_mode' => 'home',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Home checkup',
            'payment_method' => 'Card',
            'policy_ack' => '1',
        ])->assertRedirect();

        $homeAppt = Appointment::where('consult_mode', 'home')->firstOrFail();
        $homeInv = $homeAppt->invoice;
        $this->assertNull($homeAppt->online_meeting_link);
        $this->assertSame(100, $homeInv->booking_deposit);
        $this->assertSame(1400, $homeInv->vet_fee);
        $this->assertSame(100, $homeInv->online_paid_amount);
        $this->assertSame(1400, $homeInv->due_at_visit_amount);
        $this->assertSame('Card', $homeInv->payment_method);

        // 3. Online Tele-Vet checkout (Nagad): online = 550, due at visit = 0, meeting link unlocked
        $this->post('/owner/book/'.$vet->id, [
            'pet_id' => $milo->id,
            'consult_mode' => 'online',
            'visit_reason' => 'Dermatology / Skin Issue',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Itchy ear',
            'payment_method' => 'Nagad',
            'policy_ack' => '1',
        ])->assertRedirect();

        $teleAppt = Appointment::where('consult_mode', 'online')->firstOrFail();
        $teleInv = $teleAppt->invoice;
        $this->assertSame('https://meet.petshashto.bd/room/'.strtolower($teleAppt->booking_code), $teleAppt->online_meeting_link);
        $this->assertSame(100, $teleInv->booking_deposit);
        $this->assertSame(450, $teleInv->vet_fee);
        $this->assertSame(550, $teleInv->online_paid_amount);
        $this->assertSame(0, $teleInv->due_at_visit_amount);
        $this->assertSame('Nagad', $teleInv->payment_method);

        // Deleting Milo now soft-deletes (archives) because clinical/billing history exists
        $this->delete('/owner/pets/'.$milo->id)->assertRedirect(route('owner.pets.index'));
        $this->assertSoftDeleted('pets', ['id' => $milo->id]);

        // /owner/appointments displays all 3 Appointments, Tele-Vet link, (Archived) badge, Invoice links, zero cancel buttons
        $list = $this->get('/owner/appointments');
        $list->assertOk()
            ->assertSee($clinicAppt->booking_code)
            ->assertSee($homeAppt->booking_code)
            ->assertSee($teleAppt->booking_code)
            ->assertSee($teleAppt->online_meeting_link)
            ->assertSee('Milo')
            ->assertSee('(Archived)')
            ->assertSee('/invoices/'.$teleInv->id)
            ->assertDontSee('Cancel Appointment');
    }

    public function test_printable_invoice_renders_split_breakdown_and_enforces_strict_ownership_authorization(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $attendingVetUser = User::create(['name' => 'Dr. Mahmudul Hasan', 'email' => 'mahmud@example.com', 'role' => 'vet', 'password' => 'password']);
        $attendingVet = VetProfile::create([
            'user_id' => $attendingVetUser->id,
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'offers_online' => true,
            'online_fee' => 450,
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $attendingVet->syncAcceptedSpecies(['Cat']);

        $otherVetUser = User::create(['name' => 'Dr. Farzana Karim', 'email' => 'farzana@example.com', 'role' => 'vet', 'password' => 'password']);
        $ownerA = User::create(['name' => 'Farhana Rahman', 'email' => 'farhana@example.com', 'role' => 'owner', 'password' => 'password']);
        $otherOwner = User::create(['name' => 'Tanvir Ahmed', 'email' => 'tanvir@example.com', 'role' => 'owner', 'password' => 'password']);
        $admin = User::create(['name' => 'Petshashto Admin', 'email' => 'admin@example.com', 'role' => 'admin', 'password' => 'password']);

        $milo = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
        ]);

        $this->actingAs($ownerA)->post('/owner/book/'.$attendingVet->id, [
            'pet_id' => $milo->id,
            'consult_mode' => 'online',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Ear check',
            'payment_method' => 'Nagad',
            'policy_ack' => '1',
        ])->assertRedirect();

        $appointment = Appointment::firstOrFail();
        $invoice = Invoice::firstOrFail();
        $milo->delete();

        // Guest redirected to login
        $this->post('/logout');
        $this->get('/invoices/'.$invoice->id)->assertRedirect('/login');

        // Unrelated Pet Parent & unrelated Veterinarian rejected with 403
        $this->actingAs($otherOwner)->get('/invoices/'.$invoice->id)->assertForbidden();
        $this->actingAs($otherVetUser)->get('/invoices/'.$invoice->id)->assertForbidden();

        // Authorized: owning Pet Parent, attending Veterinarian, and Admin
        foreach ([$ownerA, $attendingVetUser, $admin] as $authorizedUser) {
            $this->actingAs($authorizedUser)
                ->get('/invoices/'.$invoice->id)
                ->assertOk()
                ->assertSee($invoice->invoice_no)
                ->assertSee($appointment->booking_code)
                ->assertSee('Paid Online')
                ->assertSee('Due at Visit')
                ->assertSee('৳550')
                ->assertSee('৳0')
                ->assertSee($appointment->online_meeting_link)
                ->assertSee('(Archived)')
                ->assertSee('no-print')
                ->assertDontSee('Google Maps')
                ->assertDontSee('BVC');
        }
    }
}
