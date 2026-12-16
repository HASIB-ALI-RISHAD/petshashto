<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\PromoCode;
use App\Models\PromoCodeRedemption;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\VetListingPayment;
use App\Models\VetProfile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SupportTicketsAndAdminGovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pet_parent_and_vet_can_submit_and_track_support_tickets_with_strict_appointment_ownership(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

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
        VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Dhanmondi Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 5, Dhanmondi',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $otherVetUser = User::create([
            'name' => 'Dr. Farzana Karim',
            'email' => 'farzana@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);

        $pet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
        ]);

        $otherPet = Pet::create([
            'owner_id' => $otherOwner->id,
            'name' => 'Rex',
            'species' => 'Dog',
            'breed' => 'GSD',
        ]);

        $ownerAppt = Appointment::create([
            'booking_code' => 'PS-OWN11',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => now()->addDay()->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Sneezing since morning.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        $otherAppt = Appointment::create([
            'booking_code' => 'PS-OTH22',
            'pet_id' => $otherPet->id,
            'owner_id' => $otherOwner->id,
            'vet_id' => $otherVetUser->id,
            'consult_mode' => 'online',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => now()->addDays(2)->toDateString(),
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'General wellness check.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        // Invalid category rejected
        $this->actingAs($owner)
            ->post('/owner/tickets', [
                'category' => 'Not A Valid Category',
                'subject' => 'Invalid test',
                'message' => 'This should fail category validation.',
            ])
            ->assertSessionHasErrors('category');

        // Pet Parent cannot link another Pet Parent's Appointment
        $this->actingAs($owner)
            ->post('/owner/tickets', [
                'category' => 'Booking / No-Show Dispute',
                'appointment_id' => $otherAppt->id,
                'subject' => 'Unauthorized appointment link',
                'message' => 'Trying to reference another owner appointment.',
            ])
            ->assertForbidden();

        // Pet Parent submits valid ticket linked to own Appointment
        $this->actingAs($owner)
            ->post('/owner/tickets', [
                'category' => 'Booking / No-Show Dispute',
                'appointment_id' => $ownerAppt->id,
                'subject' => 'Need to shift morning slot',
                'message' => 'Please shift PS-OWN11 to evening window if possible.',
            ])
            ->assertRedirect(route('owner.tickets.index'));

        $this->assertDatabaseHas('support_tickets', [
            'user_id' => $owner->id,
            'appointment_id' => $ownerAppt->id,
            'category' => 'Booking / No-Show Dispute',
            'status' => 'open',
        ]);

        $this->actingAs($owner)
            ->get('/owner/tickets')
            ->assertOk()
            ->assertSee('Need to shift morning slot')
            ->assertSee('PS-OWN11');

        // Veterinarian cannot link another Veterinarian's Appointment
        $this->actingAs($vetUser)
            ->post('/vet/tickets', [
                'category' => 'Clinic / Profile Issue',
                'appointment_id' => $otherAppt->id,
                'subject' => 'Cross vet appointment',
                'message' => 'Attempting to reference another veterinarian appointment.',
            ])
            ->assertForbidden();

        // Veterinarian submits general Clinic / Profile Issue ticket
        $this->actingAs($vetUser)
            ->post('/vet/tickets', [
                'category' => 'Clinic / Profile Issue',
                'appointment_id' => null,
                'subject' => 'Update Thana coverage request',
                'message' => 'Need verification of Dhanmondi clinic address display on directory.',
            ])
            ->assertRedirect(route('vet.tickets.index'));

        $this->actingAs($vetUser)
            ->get('/vet/tickets')
            ->assertOk()
            ->assertSee('Update Thana coverage request');

        // Cross-role isolation
        $this->actingAs($owner)->get('/vet/tickets')->assertForbidden();
        $this->actingAs($owner)->get('/admin/vets')->assertForbidden();
        $this->actingAs($owner)->get('/admin/tickets')->assertForbidden();
        $this->actingAs($vetUser)->get('/owner/tickets')->assertForbidden();
        $this->actingAs($vetUser)->get('/admin/tickets')->assertForbidden();
    }

    public function test_admin_dashboard_computes_exact_net_deposits_paid_listing_revenue_active_counts_and_completion_rate(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@petshashto.bd')->firstOrFail();

        // Add a ৳0 Admin Grant to confirm Monthly Listing Revenue ignores ৳0 grants
        $mahmudProfile = VetProfile::where('clinic_name', 'Dhanmondi Pet Care & Wellness Center')->firstOrFail();
        $mahmudProfile->grantListingPlanByAdmin($admin->id, 'Seeded revenue check grant');

        // From DatabaseSeeder:
        // Invoices:
        // - INV-2026-0001 (paid): 100 - 0 = 100
        // - INV-2026-0002 (paid): 100 - 0 = 100
        // - INV-2026-0003 (paid): 100 - 50 = 50
        // - INV-2026-0000 (paid): 100 - 0 = 100
        // - INV-2026-0006 (paid): 100 - 0 = 100
        // - INV-2026-0007 (paid): 100 - 0 = 100
        // - INV-2026-0008 (paid): 100 - 0 = 100
        // - INV-2026-0009 (paid): 100 - 0 = 100
        // - INV-2026-0004 (paid): 100 - 0 = 100
        // - INV-2026-0005 (refunded): excluded!
        // Total Net Deposits Collected = 8 * 100 + 50 = ৳850 (9 paid, 1 refunded)
        // Monthly Listing Revenue = 2 * 1,000 + 0 = ৳2,000 (2 paid renewals, 1 ৳0 grant)
        // Active Marketplace = 2 Parents, 4 Pets (1 archived Rio), 3/5 Vets
        // Appointments resolved = 5 completed + 1 cancelled + 1 no_show = 7 => 5/7 = 71.4%

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('৳850')
            ->assertSee('9 paid · 1 refunded (excluded)')
            ->assertSee('৳2,000')
            ->assertSee('2 paid renewals · 1 ৳0 grants')
            ->assertSee('2 Parents · 4 Pets · 3/5 Vets')
            ->assertSee('71.4%')
            ->assertSee('5 completed · 1 cancelled · 1 no-show · 3 active');
    }

    public function test_admin_vet_moderation_toggles_public_visibility_and_grants_stacked_zero_bdt_listing_extension(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $activeVetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $activeVet = VetProfile::create([
            'user_id' => $activeVetUser->id,
            'clinic_name' => 'Dhanmondi Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 5, Dhanmondi',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 3,
            'is_suspended' => false,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(15),
        ]);
        $activeVet->syncAcceptedSpecies(['Cat']);

        $expiredVetUser = User::create([
            'name' => 'Dr. Nusrat Jahan',
            'email' => 'nusrat@example.com',
            'district' => 'Chattogram',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $expiredVet = VetProfile::create([
            'user_id' => $expiredVetUser->id,
            'clinic_name' => 'Khulshi Clinic',
            'district' => 'Chattogram',
            'thana_area' => 'Khulshi',
            'clinic_address' => 'Khulshi Road 2',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 3,
            'is_suspended' => false,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->subDays(4),
        ]);
        $expiredVet->syncAcceptedSpecies(['Cat']);

        // Confirm activeVet is discoverable initially and expiredVet is hidden
        $this->get('/')->assertSee('Dhanmondi Clinic')->assertDontSee('Khulshi Clinic');

        // Suspend activeVet
        $this->actingAs($admin)
            ->followingRedirects()
            ->post('/admin/vets/'.$activeVet->id.'/toggle-suspend')
            ->assertOk()
            ->assertSee('suspended and hidden from public discovery');

        $activeVet->refresh();
        $this->assertTrue($activeVet->is_suspended);
        $this->get('/')->assertDontSee('Dhanmondi Clinic');
        $this->get('/vets/'.$activeVet->id)->assertSee('Currently Not Accepting New Bookings');

        // Restore activeVet
        $this->actingAs($admin)
            ->followingRedirects()
            ->post('/admin/vets/'.$activeVet->id.'/toggle-suspend')
            ->assertOk()
            ->assertSee('restored to active status');

        $activeVet->refresh();
        $this->assertFalse($activeVet->is_suspended);
        $this->get('/')->assertSee('Dhanmondi Clinic');

        // Admin +30d grant on unexpired vet stacks onto +15d -> +45d
        $expectedStackedExpiry = now()->addDays(15)->addDays(30)->toDateTimeString();
        $this->actingAs($admin)
            ->post('/admin/vets/'.$activeVet->id.'/grant-listing', [
                'note' => 'Goodwill extension',
            ])
            ->assertRedirect(route('admin.vets.index'));

        $activeVet->refresh();
        $this->assertSame($expectedStackedExpiry, $activeVet->listing_expires_at->toDateTimeString());
        $this->assertDatabaseHas('vet_listing_payments', [
            'vet_profile_id' => $activeVet->id,
            'entry_type' => 'admin_grant',
            'amount_bdt' => 0,
            'days_added' => 30,
            'payment_method' => 'Admin Grant',
            'granted_by_admin_id' => $admin->id,
        ]);

        // Admin +30d grant on expired vet starts fresh from now + 30d and restores public discovery
        $this->actingAs($admin)
            ->followingRedirects()
            ->post('/admin/vets/'.$expiredVet->id.'/grant-listing', [
                'note' => 'Reactivate Khulshi Clinic',
            ])
            ->assertOk()
            ->assertSee('Admin Grant');

        $expiredVet->refresh();
        $this->assertSame(now()->addDays(30)->toDateTimeString(), $expiredVet->listing_expires_at->toDateTimeString());
        $this->get('/')->assertSee('Khulshi Clinic');

        // Verify ৳0 grants did not inflate Monthly Listing Revenue (stays ৳0)
        $this->assertSame(0, (int) VetListingPayment::query()->sum('amount_bdt'));
        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('৳0')
            ->assertSee('0 paid renewals · 2 ৳0 grants');
    }

    public function test_admin_dispute_desk_resolves_tickets_and_executes_reassign_vet_and_force_reschedule_with_validation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00')); // Wednesday

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $owner = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $dog = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Rex',
            'species' => 'Dog',
            'breed' => 'German Shepherd',
        ]);

        // Current Vet (works Sat-Thu; closed Fri)
        $vetAUser = User::create([
            'name' => 'Dr. Vet A',
            'email' => 'veta@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vetA = VetProfile::create([
            'user_id' => $vetAUser->id,
            'clinic_name' => 'Clinic A',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 1',
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'offers_online' => true,
            'online_fee' => 450,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 1,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetA->syncAcceptedSpecies(['Cat', 'Dog']);

        // Suspended Vet (invalid reassignment target)
        $suspendedUser = User::create(['name' => 'Dr. Suspended', 'email' => 'susp@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $suspendedVet = VetProfile::create([
            'user_id' => $suspendedUser->id,
            'clinic_name' => 'Suspended Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'clinic_address' => 'Road 2',
            'offers_clinic' => true,
            'offers_online' => true,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'is_suspended' => true,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $suspendedVet->syncAcceptedSpecies(['Dog']);

        // Cat-only Vet (incompatible species for Rex the Dog)
        $catOnlyUser = User::create(['name' => 'Dr. CatOnly', 'email' => 'catonly@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $catOnlyVet = VetProfile::create([
            'user_id' => $catOnlyUser->id,
            'clinic_name' => 'CatOnly Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Uttara',
            'clinic_address' => 'Road 3',
            'offers_clinic' => true,
            'offers_online' => true,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $catOnlyVet->syncAcceptedSpecies(['Cat']);

        // Clinic-only Vet (does not offer online Tele-Vet mode)
        $clinicOnlyUser = User::create(['name' => 'Dr. ClinicOnly', 'email' => 'cliniconly@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $clinicOnlyVet = VetProfile::create([
            'user_id' => $clinicOnlyUser->id,
            'clinic_name' => 'ClinicOnly Center',
            'district' => 'Dhaka',
            'thana_area' => 'Mirpur',
            'clinic_address' => 'Road 4',
            'offers_clinic' => true,
            'offers_online' => false,
            'offers_home_visit' => false,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $clinicOnlyVet->syncAcceptedSpecies(['Dog']);

        // Eligible Active Vet B (accepts Dog + offers online, slots_per_window = 1)
        $vetBUser = User::create(['name' => 'Dr. Vet B', 'email' => 'vetb@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $vetB = VetProfile::create([
            'user_id' => $vetBUser->id,
            'clinic_name' => 'Clinic B',
            'district' => 'Dhaka',
            'thana_area' => 'Gulshan',
            'clinic_address' => 'Road 5',
            'offers_clinic' => true,
            'clinic_fee' => 700,
            'offers_online' => true,
            'online_fee' => 500,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 1,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetB->syncAcceptedSpecies(['Cat', 'Dog']);

        $thursdayDate = '2026-12-17';
        $fridayDate = '2026-12-18';
        $saturdayDate = '2026-12-19';

        $appt = Appointment::create([
            'booking_code' => 'PS-DISPUTE1',
            'pet_id' => $dog->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'online',
            'visit_reason' => 'Dermatology / Skin Issue',
            'appointment_date' => $thursdayDate,
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Itchy paws.',
            'triage_level' => 'URGENT',
            'online_meeting_link' => 'https://meet.petshashto.bd/room/ps-dispute1',
            'status' => 'confirmed',
        ]);
        $invoice = Invoice::create([
            'invoice_no' => 'INV-DISP-01',
            'appointment_id' => $appt->id,
            'booking_deposit' => 100,
            'promo_discount' => 0,
            'vet_fee' => 450,
            'online_paid_amount' => 550,
            'due_at_visit_amount' => 0,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        // Fill Vet A's Evening window on Thursday so Force-Reschedule capacity guard is exercised
        Appointment::create([
            'booking_code' => 'PS-FULLA',
            'pet_id' => $dog->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => $thursdayDate,
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Existing booking occupying full slot.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        // Fill Vet B's Morning window on Thursday so capacity check on reassign_vet is exercised
        Appointment::create([
            'booking_code' => 'PS-FULLB',
            'pet_id' => $dog->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetBUser->id,
            'consult_mode' => 'online',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => $thursdayDate,
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Existing booking occupying Vet B morning.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        $ticket = SupportTicket::create([
            'ticket_code' => 'TKT-9001A',
            'user_id' => $owner->id,
            'appointment_id' => $appt->id,
            'category' => 'Booking / No-Show Dispute',
            'subject' => 'Please shift or reassign PS-DISPUTE1',
            'message' => 'Cannot attend Thursday morning.',
            'status' => 'open',
        ]);

        // Reassign guards: suspended, incompatible species, non-offered mode, full window
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $suspendedVet->id,
        ])->assertSessionHasErrors('target_vet_profile_id');

        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $catOnlyVet->id,
        ])->assertSessionHasErrors('target_vet_profile_id');

        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $clinicOnlyVet->id,
        ])->assertSessionHasErrors('target_vet_profile_id');

        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $vetB->id,
            'appointment_date' => $thursdayDate,
            'time_window' => 'Morning (10AM-1PM)',
        ])->assertSessionHasErrors('time_window');

        // Reassign succeeds onto open slot with Vet B
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $vetB->id,
            'appointment_date' => $thursdayDate,
            'time_window' => 'Evening (5PM-9PM)',
        ])->assertRedirect(route('admin.tickets.index'));

        $appt->refresh();
        $invoice->refresh();
        $this->assertSame($vetBUser->id, (int) $appt->vet_id);
        $this->assertSame('Evening (5PM-9PM)', $appt->time_window);
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertSame(550, (int) $invoice->online_paid_amount);

        // Force-Reschedule guards: closed Friday
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'force_reschedule',
            'appointment_date' => $fridayDate,
            'time_window' => 'Morning (10AM-1PM)',
        ])->assertSessionHasErrors('appointment_date');

        // Force-Reschedule alongside optional support ticket resolution note resolves linked ticket atomically
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'force_reschedule',
            'appointment_date' => $saturdayDate,
            'time_window' => 'Morning (10AM-1PM)',
            'support_ticket_id' => $ticket->id,
            'admin_resolution_note' => 'Reassigned to Dr. Vet B and rescheduled to Saturday Morning with deposit carried forward.',
        ])->assertRedirect(route('admin.tickets.index'));

        $appt->refresh();
        $this->assertSame($saturdayDate, $appt->appointment_date->toDateString());
        $this->assertSame('Morning (10AM-1PM)', $appt->time_window);
        $this->assertSame('paid', $invoice->fresh()->payment_status);

        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'status' => 'resolved',
            'admin_resolution_note' => 'Reassigned to Dr. Vet B and rescheduled to Saturday Morning with deposit carried forward.',
        ]);

        // Separate resolve endpoint also updates status and resolution note cleanly
        $this->actingAs($admin)
            ->post('/admin/tickets/'.$ticket->id.'/resolve', [
                'status' => 'resolved',
                'admin_resolution_note' => 'Confirmed with Pet Parent: reassigned to Dr. Vet B and moved to Saturday Morning.',
            ])
            ->assertRedirect(route('admin.tickets.index'));

        $this->actingAs($owner)
            ->get('/owner/tickets')
            ->assertOk()
            ->assertSee('Resolved')
            ->assertSee('Confirmed with Pet Parent: reassigned to Dr. Vet B and moved to Saturday Morning.');
    }

    public function test_admin_cancel_and_refund_intervention_marks_refunded_releases_promo_redemption_and_updates_net_deposits(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $owner = User::create([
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
            'clinic_name' => 'Dhanmondi Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 5, Dhanmondi',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetProfile->syncAcceptedSpecies(['Dog']);

        $dog = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Rex',
            'species' => 'Dog',
            'breed' => 'German Shepherd',
        ]);

        $promo = PromoCode::create([
            'code' => 'PAWS50',
            'discount_type' => 'flat',
            'discount_value' => 50,
            'max_uses' => 10,
            'expires_at' => now()->addDays(15)->toDateString(),
            'is_active' => true,
        ]);

        $appt = Appointment::create([
            'booking_code' => 'PS-CANCEL9',
            'pet_id' => $dog->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => now()->addDay()->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Annual booster check.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        Invoice::create([
            'invoice_no' => 'INV-REF-99',
            'appointment_id' => $appt->id,
            'booking_deposit' => 100,
            'promo_code_id' => $promo->id,
            'promo_code_snapshot' => 'PAWS50',
            'promo_discount' => 50,
            'vet_fee' => 500,
            'online_paid_amount' => 50,
            'due_at_visit_amount' => 500,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        PromoCodeRedemption::create([
            'promo_code_id' => $promo->id,
            'user_id' => $owner->id,
            'appointment_id' => $appt->id,
            'discount_amount' => 50,
            'created_at' => now(),
        ]);

        // Confirm Net Deposits Collected starts at ৳50
        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('৳50');

        // Execute Admin Cancel & Refund Deposit
        $this->actingAs($admin)
            ->post('/admin/appointments/'.$appt->id.'/intervene', [
                'action' => 'cancel_refund',
                'cancellation_reason' => 'Admin verified clinic closure exception.',
            ])
            ->assertRedirect(route('admin.tickets.index'));

        $appt->refresh();
        $invoice = $appt->invoice()->firstOrFail();

        $this->assertSame('cancelled', $appt->status);
        $this->assertSame('admin', $appt->cancelled_by_role);
        $this->assertSame('Admin verified clinic closure exception.', $appt->cancellation_reason);

        $this->assertSame('refunded', $invoice->payment_status);
        $this->assertNotNull($invoice->refunded_at);
        $this->assertSame('PAWS50', $invoice->promo_code_snapshot);

        // Promo redemption released so Pet Parent can apply PAWS50 again
        $this->assertDatabaseMissing('promo_code_redemptions', [
            'appointment_id' => $appt->id,
        ]);

        $this->actingAs($owner)
            ->postJson('/owner/promo/validate', [
                'code' => 'PAWS50',
                'vet_profile_id' => $vetProfile->id,
                'consult_mode' => 'clinic',
            ])
            ->assertOk()
            ->assertJson(['valid' => true, 'discount_amount' => 50]);

        // Admin Net Deposits Collected now excludes the refunded invoice (৳0)
        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('0 paid · 1 refunded (excluded)');
    }
}
