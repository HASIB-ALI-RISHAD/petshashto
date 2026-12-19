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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class QaM4AdminGovernanceAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_role_middleware_and_support_ticket_validation_and_archived_pet_rendering(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-qa@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $owner = User::create([
            'name' => 'Owner One',
            'email' => 'owner1-qa@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $otherOwner = User::create([
            'name' => 'Owner Two',
            'email' => 'owner2-qa@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $vetUser = User::create([
            'name' => 'Dr. Vet One',
            'email' => 'vet1-qa@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vetProfile = VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Vet One Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 1',
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_expires_at' => now()->addDays(20),
        ]);

        $archivedPet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'ArchivedRio',
            'species' => 'Bird',
            'breed' => 'Cockatiel',
        ]);

        $otherPet = Pet::create([
            'owner_id' => $otherOwner->id,
            'name' => 'OtherRex',
            'species' => 'Dog',
            'breed' => 'Deshi',
        ]);

        $appt = Appointment::create([
            'booking_code' => 'PS-ARCH01',
            'pet_id' => $archivedPet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => now()->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Wing checkup.',
            'triage_level' => 'ROUTINE',
            'status' => 'completed',
        ]);
        $archivedPet->delete(); // Archive pet after historical appointment

        $otherAppt = Appointment::create([
            'booking_code' => 'PS-OTH99',
            'pet_id' => $otherPet->id,
            'owner_id' => $otherOwner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => now()->addDay()->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Routine check.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        // Guests redirected to login across M4 routes
        foreach (['/owner/tickets', '/vet/tickets', '/admin/dashboard', '/admin/vets', '/admin/promos', '/admin/tickets'] as $uri) {
            $this->get($uri)->assertRedirect(route('login'));
        }

        // Admin cannot access owner/vet ticket portals
        $this->actingAs($admin)->get('/owner/tickets')->assertForbidden();
        $this->actingAs($admin)->get('/vet/tickets')->assertForbidden();

        // Owner/vet cannot access admin mutation routes
        $this->actingAs($owner)->post('/admin/promos', ['code' => 'HACK50'])->assertForbidden();
        $this->actingAs($vetUser)->post('/admin/vets/'.$vetProfile->id.'/toggle-suspend')->assertForbidden();

        // Support ticket validation boundaries
        $this->actingAs($owner)->post('/owner/tickets', [
            'category' => 'Bug Report',
            'appointment_id' => 'not-an-int',
            'subject' => 'ab',
            'message' => 'short',
        ])->assertSessionHasErrors(['appointment_id', 'subject', 'message']);

        // Non-existent appointment_id rejected cleanly
        $this->actingAs($owner)->post('/owner/tickets', [
            'category' => 'Bug Report',
            'appointment_id' => 999999,
            'subject' => 'Valid Subject',
            'message' => 'Valid detailed support message body.',
        ])->assertSessionHasErrors('appointment_id');

        // Cross-owner appointment_id blocked with 403
        $this->actingAs($owner)->post('/owner/tickets', [
            'category' => 'Booking / No-Show Dispute',
            'appointment_id' => $otherAppt->id,
            'subject' => 'Cross-owner attempt',
            'message' => 'Attempting to attach another owner appointment.',
        ])->assertForbidden();

        // Owner submits ticket linked to appointment with archived pet
        $this->actingAs($owner)->post('/owner/tickets', [
            'category' => 'Deposit / Refund Issue',
            'appointment_id' => $appt->id,
            'subject' => 'Archived pet invoice query',
            'message' => 'Checking receipt details for historical visit.',
        ])->assertRedirect(route('owner.tickets.index'));

        // Both Owner tickets page and Admin Dispute Desk render archived pet without null crash
        $this->actingAs($owner)
            ->get('/owner/tickets')
            ->assertOk()
            ->assertSee('ArchivedRio')
            ->assertSee('(Archived)');

        $this->actingAs($admin)
            ->get('/admin/tickets')
            ->assertOk()
            ->assertSee('ArchivedRio')
            ->assertSee('(Archived)');
    }

    public function test_admin_tickets_filtering_resolve_validation_and_mismatched_ticket_guard(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-flt@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);
        $owner = User::create([
            'name' => 'Owner User',
            'email' => 'owner-flt@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $vetUser = User::create([
            'name' => 'Dr. Vet',
            'email' => 'vet-flt@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Filter Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 1',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $pet = Pet::create(['owner_id' => $owner->id, 'name' => 'Milo', 'species' => 'Cat', 'breed' => 'Deshi']);

        $appt1 = Appointment::create([
            'booking_code' => 'PS-FLT01',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        $appt2 = Appointment::create([
            'booking_code' => 'PS-FLT02',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Completed checkup.',
            'triage_level' => 'ROUTINE',
            'status' => 'completed',
        ]);

        $openTicket = SupportTicket::create([
            'ticket_code' => 'TKT-OPN01',
            'user_id' => $owner->id,
            'appointment_id' => $appt1->id,
            'category' => 'Booking / No-Show Dispute',
            'subject' => 'Open Ticket Subject',
            'message' => 'Open ticket detailed message.',
            'status' => 'open',
        ]);

        $resolvedTicket = SupportTicket::create([
            'ticket_code' => 'TKT-RES02',
            'user_id' => $owner->id,
            'appointment_id' => $appt2->id,
            'category' => 'Bug Report',
            'subject' => 'Resolved Ticket Subject',
            'message' => 'Resolved ticket detailed message.',
            'status' => 'resolved',
            'admin_resolution_note' => 'Already closed.',
        ]);

        // Status filter pills + invalid filter fallback
        $this->actingAs($admin)->get('/admin/tickets?status=open')->assertOk()->assertSee('TKT-OPN01')->assertDontSee('TKT-RES02');
        $this->actingAs($admin)->get('/admin/tickets?status=resolved')->assertOk()->assertSee('TKT-RES02')->assertDontSee('TKT-OPN01');
        $this->actingAs($admin)->get('/admin/tickets?status=bogus')->assertOk()->assertSee('TKT-OPN01')->assertSee('TKT-RES02');

        // Resolve validation rejects short note and invalid status
        $this->actingAs($admin)->post('/admin/tickets/'.$openTicket->id.'/resolve', [
            'status' => 'invalid_status',
            'admin_resolution_note' => 'ok',
        ])->assertSessionHasErrors(['status', 'admin_resolution_note']);

        // Update to in_progress
        $this->actingAs($admin)->post('/admin/tickets/'.$openTicket->id.'/resolve', [
            'status' => 'in_progress',
            'admin_resolution_note' => 'Reviewing with clinic manager.',
        ])->assertRedirect(route('admin.tickets.index'));
        $this->assertSame('in_progress', $openTicket->fresh()->status);

        // Intervene on non-actionable completed appointment rejected cleanly
        $this->actingAs($admin)->post('/admin/appointments/'.$appt2->id.'/intervene', [
            'action' => 'cancel_refund',
            'cancellation_reason' => 'Cannot cancel completed visit',
        ])->assertSessionHasErrors('action');

        // Mismatched support_ticket_id (belongs to appt1, not appt2, or vice versa) must NOT resolve wrong ticket
        $otherTicket = SupportTicket::create([
            'ticket_code' => 'TKT-MIS03',
            'user_id' => $owner->id,
            'appointment_id' => $appt2->id,
            'category' => 'Bug Report',
            'subject' => 'Other Appt Ticket',
            'message' => 'Belongs to appt2 not appt1.',
            'status' => 'open',
        ]);

        $this->actingAs($admin)->post('/admin/appointments/'.$appt1->id.'/intervene', [
            'action' => 'force_reschedule',
            'appointment_date' => '2026-12-19',
            'time_window' => 'Evening (5PM-9PM)',
            'support_ticket_id' => $otherTicket->id,
            'admin_resolution_note' => 'Should not close unrelated ticket.',
        ])->assertRedirect(route('admin.tickets.index'));

        $this->assertSame('open', $otherTicket->fresh()->status);
    }

    public function test_admin_intervention_rejects_invalid_calendar_dates_expired_vet_and_double_cancel(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create(['name' => 'Admin', 'email' => 'adm-d@example.com', 'district' => 'Dhaka', 'role' => 'admin', 'password' => 'password']);
        $owner = User::create(['name' => 'Owner', 'email' => 'own-d@example.com', 'district' => 'Dhaka', 'role' => 'owner', 'password' => 'password']);

        $vetAUser = User::create(['name' => 'Vet A', 'email' => 'veta-d@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $vetA = VetProfile::create([
            'user_id' => $vetAUser->id,
            'clinic_name' => 'Vet A Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 1',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 2,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetA->syncAcceptedSpecies(['Cat']);

        $expiredVetUser = User::create(['name' => 'Expired Vet', 'email' => 'exp-d@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $expiredVet = VetProfile::create([
            'user_id' => $expiredVetUser->id,
            'clinic_name' => 'Expired Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'clinic_address' => 'Road 2',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 2,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->subDay(),
        ]);
        $expiredVet->syncAcceptedSpecies(['Cat']);

        $activeVetBUser = User::create(['name' => 'Vet B', 'email' => 'vetb-d@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $vetB = VetProfile::create([
            'user_id' => $activeVetBUser->id,
            'clinic_name' => 'Vet B Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Gulshan',
            'clinic_address' => 'Road 3',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)'],
            'slots_per_window' => 2,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vetB->syncAcceptedSpecies(['Cat']);

        $cat = Pet::create(['owner_id' => $owner->id, 'name' => 'Bella', 'species' => 'Cat', 'breed' => 'Deshi']);

        $appt = Appointment::create([
            'booking_code' => 'PS-DATE1',
            'pet_id' => $cat->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Sneezing.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-DATE-1',
            'appointment_id' => $appt->id,
            'booking_deposit' => 100,
            'promo_discount' => 0,
            'vet_fee' => 500,
            'online_paid_amount' => 100,
            'due_at_visit_amount' => 500,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        // Reassign to expired vet rejected
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $expiredVet->id,
        ])->assertSessionHasErrors('target_vet_profile_id');

        // Reassign to same vet rejected
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $vetA->id,
        ])->assertSessionHasErrors('target_vet_profile_id');

        // Invalid calendar dates (2026-02-30) must fail validation cleanly, never 500
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'reassign_vet',
            'target_vet_profile_id' => $vetB->id,
            'appointment_date' => '2026-02-30',
            'time_window' => 'Morning (10AM-1PM)',
        ])->assertSessionHasErrors('appointment_date');

        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'force_reschedule',
            'appointment_date' => '2026-02-30',
            'time_window' => 'Morning (10AM-1PM)',
        ])->assertSessionHasErrors('appointment_date');

        // Out-of-horizon date (> 30 days) and unconfigured window rejected
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'force_reschedule',
            'appointment_date' => now()->addDays(31)->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
        ])->assertSessionHasErrors('appointment_date');

        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'force_reschedule',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Nonexistent Slot',
        ])->assertSessionHasErrors('time_window');

        // Cancel & refund requires reason
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'cancel_refund',
            'cancellation_reason' => 'no',
        ])->assertSessionHasErrors('cancellation_reason');

        // Valid cancel & refund
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'cancel_refund',
            'cancellation_reason' => 'Clinic power outage.',
        ])->assertRedirect(route('admin.tickets.index'));

        // Double cancel_refund blocked
        $this->actingAs($admin)->post('/admin/appointments/'.$appt->id.'/intervene', [
            'action' => 'cancel_refund',
            'cancellation_reason' => 'Duplicate cancel attempt.',
        ])->assertSessionHasErrors('action');
    }

    public function test_admin_force_reschedule_locks_appointment_first_so_concurrent_reassignment_cannot_cause_stale_vet_overbooking(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create(['name' => 'Admin', 'email' => 'adm-lock@example.com', 'district' => 'Dhaka', 'role' => 'admin', 'password' => 'password']);
        $owner = User::create(['name' => 'Owner', 'email' => 'own-lock@example.com', 'district' => 'Dhaka', 'role' => 'owner', 'password' => 'password']);

        $vetAUser = User::create(['name' => 'Vet A', 'email' => 'veta-lock@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $vetA = VetProfile::create([
            'user_id' => $vetAUser->id,
            'clinic_name' => 'Vet A Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 1',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 3,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $vetBUser = User::create(['name' => 'Vet B', 'email' => 'vetb-lock@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $vetB = VetProfile::create([
            'user_id' => $vetBUser->id,
            'clinic_name' => 'Vet B Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Gulshan',
            'clinic_address' => 'Road 2',
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 1,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $cat = Pet::create(['owner_id' => $owner->id, 'name' => 'Milo', 'species' => 'Cat', 'breed' => 'Persian']);

        $targetAppt = Appointment::create([
            'booking_code' => 'PS-LOCK01',
            'pet_id' => $cat->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetAUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        // Vet B's Evening window on 2026-12-17 is ALREADY FULL (1/1)
        Appointment::create([
            'booking_code' => 'PS-FULLB1',
            'pet_id' => $cat->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetBUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Occupying Vet B slot.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);

        // Simulate a concurrent reassign_vet completing right after route model binding / before lock acquisition
        // by hooking VetProfile::retrieved when handleForceReschedule loads Vet A before locking the Appointment.
        $simulatedRace = false;
        VetProfile::retrieved(function (VetProfile $profile) use (&$simulatedRace, $vetA, $targetAppt, $vetBUser): void {
            if (! $simulatedRace && (int) $profile->id === (int) $vetA->id) {
                $simulatedRace = true;
                DB::table('appointments')
                    ->where('id', $targetAppt->id)
                    ->update(['vet_id' => $vetBUser->id]);
            }
        });

        $response = $this->actingAs($admin)->post('/admin/appointments/'.$targetAppt->id.'/intervene', [
            'action' => 'force_reschedule',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Evening (5PM-9PM)',
        ]);

        // Vet B's Evening slot is already FULL (1/1); force_reschedule MUST reject with time_window error,
        // NOT validate against stale Vet A and overbook Vet B's Evening window!
        $response->assertSessionHasErrors('time_window');
        $this->assertSame(
            1,
            Appointment::query()
                ->where('vet_id', $vetBUser->id)
                ->where('appointment_date', '2026-12-17')
                ->where('time_window', 'Evening (5PM-9PM)')
                ->count()
        );
    }

    public function test_admin_promo_crud_boundaries_and_duplicate_code_concurrency_race(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create(['name' => 'Admin', 'email' => 'adm-p@example.com', 'district' => 'Dhaka', 'role' => 'admin', 'password' => 'password']);
        $owner = User::create(['name' => 'Owner', 'email' => 'own-p@example.com', 'district' => 'Dhaka', 'role' => 'owner', 'password' => 'password']);
        $vet = User::create(['name' => 'Vet', 'email' => 'vet-p@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $pet = Pet::create(['owner_id' => $owner->id, 'name' => 'Milo', 'species' => 'Cat', 'breed' => 'Deshi']);

        // Validation boundaries
        $this->actingAs($admin)->post('/admin/promos', [
            'code' => 'BAD CODE!',
            'discount_type' => 'percent',
            'discount_value' => 150,
            'expires_at' => '2026-02-30',
        ])->assertSessionHasErrors(['code', 'discount_value', 'expires_at']);

        // Normalization on store
        $this->actingAs($admin)->post('/admin/promos', [
            'code' => '  winter_25  ',
            'discount_type' => 'percent',
            'discount_value' => 25,
            'max_discount_bdt' => 40,
            'max_uses' => 10,
            'expires_at' => '2026-12-31',
        ])->assertRedirect(route('admin.promos.index'));

        $promo = PromoCode::where('code', 'WINTER_25')->firstOrFail();
        $this->assertTrue($promo->is_active);

        // Toggle inactive & back active
        $this->actingAs($admin)->post('/admin/promos/'.$promo->id.'/toggle')->assertRedirect(route('admin.promos.index'));
        $this->assertFalse($promo->fresh()->is_active);
        $this->actingAs($admin)->post('/admin/promos/'.$promo->id.'/toggle')->assertRedirect(route('admin.promos.index'));
        $this->assertTrue($promo->fresh()->is_active);

        // Delete unused succeeds
        $unused = PromoCode::create(['code' => 'UNUSED10', 'discount_type' => 'flat', 'discount_value' => 10, 'is_active' => true]);
        $this->actingAs($admin)->delete('/admin/promos/'.$unused->id)->assertRedirect(route('admin.promos.index'));
        $this->assertDatabaseMissing('promo_codes', ['id' => $unused->id]);

        // Delete redeemed blocked
        $appt = Appointment::create([
            'booking_code' => 'PS-PR01',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vet->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Check.',
            'triage_level' => 'ROUTINE',
            'status' => 'confirmed',
        ]);
        PromoCodeRedemption::create([
            'promo_code_id' => $promo->id,
            'user_id' => $owner->id,
            'appointment_id' => $appt->id,
            'discount_amount' => 25,
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->followingRedirects()
            ->delete('/admin/promos/'.$promo->id)
            ->assertOk()
            ->assertSee('has existing redemptions and cannot be deleted');
        $this->assertDatabaseHas('promo_codes', ['id' => $promo->id]);

        // Simulated TOCTOU duplicate-code race between validation and INSERT must NOT crash with HTTP 500
        $injected = false;
        PromoCode::creating(function (PromoCode $model) use (&$injected): void {
            if (! $injected && $model->code === 'RACE_CODE') {
                $injected = true;
                DB::table('promo_codes')->insert([
                    'code' => 'RACE_CODE',
                    'discount_type' => 'flat',
                    'discount_value' => 50,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $raceResponse = $this->actingAs($admin)->post('/admin/promos', [
            'code' => 'race_code',
            'discount_type' => 'flat',
            'discount_value' => 50,
        ]);

        $this->assertNotSame(500, $raceResponse->getStatusCode());
        $raceResponse->assertSessionHasErrors('code');
    }

    public function test_admin_dashboard_zero_data_kpis_and_stacked_listing_grant_math(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $admin = User::create(['name' => 'Admin', 'email' => 'adm-k@example.com', 'district' => 'Dhaka', 'role' => 'admin', 'password' => 'password']);

        // Zero-data baseline: 0.0% completion rate, 0 deposits, 0 listing revenue
        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('৳0')
            ->assertSee('0.0%')
            ->assertSee('0 Parents · 0 Pets · 0/0 Vets');

        // Stacked grant math
        $vetUser = User::create(['name' => 'Dr. Stack', 'email' => 'stack@example.com', 'district' => 'Dhaka', 'role' => 'vet', 'password' => 'password']);
        $vet = VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Stack Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9',
            'listing_plan_type' => 'trial',
            'listing_expires_at' => now()->addDays(10),
            'available_windows' => ['Morning (10AM-1PM)'],
        ]);

        $this->actingAs($admin)->post('/admin/vets/'.$vet->id.'/grant-listing', ['note' => 'First grant'])->assertRedirect(route('admin.vets.index'));
        $this->actingAs($admin)->post('/admin/vets/'.$vet->id.'/grant-listing', ['note' => 'Second grant'])->assertRedirect(route('admin.vets.index'));

        $vet->refresh();
        $this->assertSame(now()->addDays(70)->toDateTimeString(), $vet->listing_expires_at->toDateTimeString());
        $this->assertSame(2, VetListingPayment::query()->where('entry_type', 'admin_grant')->count());
        $this->assertSame(0, (int) VetListingPayment::query()->sum('amount_bdt'));
    }

    public function test_non_numeric_route_parameters_return_404_instead_of_500(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'own-r@example.com', 'district' => 'Dhaka', 'role' => 'owner', 'password' => 'password']);
        $admin = User::create(['name' => 'Admin', 'email' => 'adm-r@example.com', 'district' => 'Dhaka', 'role' => 'admin', 'password' => 'password']);

        $this->get('/vets/non-numeric')->assertNotFound();
        $this->get('/vets/non-numeric/availability')->assertNotFound();
        $this->actingAs($owner)->post('/owner/pets/abc/restore')->assertNotFound();
        $this->actingAs($admin)->post('/admin/tickets/abc/resolve', ['admin_resolution_note' => 'Test'])->assertNotFound();
        $this->actingAs($admin)->post('/admin/promos/abc/toggle')->assertNotFound();
    }

    public function test_array_query_and_form_inputs_do_not_trigger_array_to_string_500s(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'adm-arr@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        // POST /admin/promos with array code[] and/or discount_type[] must return clean validation errors, never 500
        $respCodeArr = $this->actingAs($admin)->post('/admin/promos', [
            'code' => ['ABC'],
            'discount_type' => 'flat',
            'discount_value' => 50,
        ]);
        $this->assertNotSame(500, $respCodeArr->getStatusCode());
        $respCodeArr->assertRedirect()->assertSessionHasErrors('code');

        $respTypeArr = $this->actingAs($admin)->post('/admin/promos', [
            'code' => 'VALIDABC',
            'discount_type' => ['flat'],
            'discount_value' => 50,
        ]);
        $this->assertNotSame(500, $respTypeArr->getStatusCode());
        $respTypeArr->assertRedirect()->assertSessionHasErrors('discount_type');

        $respBothJson = $this->actingAs($admin)->postJson('/admin/promos', [
            'code' => ['ABC'],
            'discount_type' => ['flat'],
            'discount_value' => 50,
        ]);
        $this->assertNotSame(500, $respBothJson->getStatusCode());
        $respBothJson->assertStatus(422)->assertJsonValidationErrors(['code', 'discount_type']);

        // GET /admin/tickets?status[]=open must return 200 OK cleanly without Array to string conversion 500
        $ticketsResp = $this->actingAs($admin)->get('/admin/tickets?status[]=open');
        $ticketsResp->assertOk();
    }

    public function test_named_routes_and_m4_views_contain_zero_legacy_glossary_terms(): void
    {
        $expectedRoutes = [
            'home', 'vets.index', 'vets.show', 'vets.availability',
            'login', 'login.attempt', 'register', 'register.store', 'logout',
            'owner.dashboard', 'owner.pets.index', 'owner.pets.store', 'owner.pets.show',
            'owner.pets.update', 'owner.pets.destroy', 'owner.pets.restore',
            'owner.pets.preventive-records.store', 'owner.preventive-records.update', 'owner.preventive-records.destroy',
            'owner.favorites.toggle', 'owner.promo.validate', 'owner.ai.triage', 'owner.pets.ai-advisor',
            'owner.book', 'owner.book.store', 'owner.appointments.index', 'owner.appointments.review',
            'owner.care-plans.index', 'owner.care-tasks.checkoff', 'owner.tickets.index', 'owner.tickets.store',
            'invoices.show', 'prescriptions.show',
            'vet.dashboard', 'vet.appointments.show', 'vet.appointments.start', 'vet.appointments.reschedule',
            'vet.appointments.cancel', 'vet.appointments.no-show', 'vet.appointments.complete', 'vet.appointments.ai-soap',
            'vet.prescriptions.amend', 'vet.settings', 'vet.settings.update', 'vet.listing', 'vet.listing.renew',
            'vet.tickets.index', 'vet.tickets.store',
            'admin.dashboard', 'admin.vets.index', 'admin.vets.toggle-suspend', 'admin.vets.grant-listing',
            'admin.promos.index', 'admin.promos.store', 'admin.promos.toggle', 'admin.promos.destroy',
            'admin.tickets.index', 'admin.tickets.resolve', 'admin.appointments.intervene',
        ];

        $this->assertCount(59, $expectedRoutes);
        foreach ($expectedRoutes as $routeName) {
            $this->assertTrue(Route::has($routeName), "Missing named route: {$routeName}");
        }

        $m4Views = [
            resource_path('views/support/tickets.blade.php'),
            resource_path('views/admin/dashboard.blade.php'),
            resource_path('views/admin/vets/index.blade.php'),
            resource_path('views/admin/promos/index.blade.php'),
            resource_path('views/admin/tickets/index.blade.php'),
            resource_path('views/admin/tickets/_intervention_panel.blade.php'),
        ];

        foreach ($m4Views as $viewPath) {
            $content = (string) file_get_contents($viewPath);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(bvc|chamber|sploot)\b|booking\s+fee|protection\s+fee|pro\s+tier|featured\s+pro|care\s+pass/i',
                $content,
                "Legacy glossary term found in {$viewPath}"
            );
        }
    }
}
