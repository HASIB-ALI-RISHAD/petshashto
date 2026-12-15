<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class FavoritesAndListingPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pet_parent_can_toggle_favorite_veterinarian_and_non_owners_are_blocked(): void
    {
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
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vet->syncAcceptedSpecies(['Cat', 'Dog']);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $otherVet = User::create([
            'name' => 'Dr. Farzana Karim',
            'email' => 'farzana@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        // Guest redirects to login
        $this->post('/owner/favorites/'.$vet->id.'/toggle')
            ->assertRedirect('/login');

        // Non-Pet-Parent roles rejected with 403
        $this->actingAs($otherVet)
            ->post('/owner/favorites/'.$vet->id.'/toggle')
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/owner/favorites/'.$vet->id.'/toggle')
            ->assertForbidden();

        // Pet Parent saves Veterinarian via AJAX
        $this->actingAs($owner)
            ->postJson('/owner/favorites/'.$vet->id.'/toggle')
            ->assertOk()
            ->assertExactJson(['saved' => true]);

        $this->assertDatabaseHas('favorite_vets', [
            'user_id' => $owner->id,
            'vet_profile_id' => $vet->id,
        ]);

        // Directory and public profile reflect Saved state and toggle URL
        $togglePath = '/owner/favorites/'.$vet->id.'/toggle';
        $this->actingAs($owner)
            ->get('/')
            ->assertOk()
            ->assertSee($togglePath)
            ->assertSee('Saved');

        $this->actingAs($owner)
            ->get('/vets/'.$vet->id)
            ->assertOk()
            ->assertSee($togglePath)
            ->assertSee('Saved');

        // Second toggle unsaves Veterinarian
        $this->actingAs($owner)
            ->postJson('/owner/favorites/'.$vet->id.'/toggle')
            ->assertOk()
            ->assertExactJson(['saved' => false]);

        $this->assertDatabaseMissing('favorite_vets', [
            'user_id' => $owner->id,
            'vet_profile_id' => $vet->id,
        ]);

        // Cascade cleanup when VetProfile is deleted
        $this->actingAs($owner)
            ->postJson('/owner/favorites/'.$vet->id.'/toggle')
            ->assertOk()
            ->assertExactJson(['saved' => true]);

        $vet->delete();

        $this->assertDatabaseMissing('favorite_vets', [
            'user_id' => $owner->id,
            'vet_profile_id' => $vet->id,
        ]);
    }

    public function test_owner_dashboard_displays_saved_veterinarians_unavailable_badges_and_empty_state(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        // Empty state with directory link
        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Saved Veterinarians')
            ->assertSee('/#directory');

        $activeUser = User::create(['name' => 'Dr. Active', 'email' => 'active@example.com', 'role' => 'vet', 'password' => 'password']);
        $activeVet = VetProfile::create([
            'user_id' => $activeUser->id,
            'clinic_name' => 'Active Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 5',
            'available_windows' => ['Morning (10AM-1PM)'],
            'is_suspended' => false,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(10),
        ]);
        $activeVet->syncAcceptedSpecies(['Cat']);

        $expiredUser = User::create(['name' => 'Dr. Expired', 'email' => 'expired@example.com', 'role' => 'vet', 'password' => 'password']);
        $expiredVet = VetProfile::create([
            'user_id' => $expiredUser->id,
            'clinic_name' => 'Expired Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'clinic_address' => 'Road 11',
            'available_windows' => ['Morning (10AM-1PM)'],
            'is_suspended' => false,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->subDay(),
        ]);
        $expiredVet->syncAcceptedSpecies(['Dog']);

        $suspendedUser = User::create(['name' => 'Dr. Suspended', 'email' => 'suspended@example.com', 'role' => 'vet', 'password' => 'password']);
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

        $this->actingAs($owner)->postJson('/owner/favorites/'.$activeVet->id.'/toggle')->assertOk();
        $this->actingAs($owner)->postJson('/owner/favorites/'.$expiredVet->id.'/toggle')->assertOk();
        $this->actingAs($owner)->postJson('/owner/favorites/'.$suspendedVet->id.'/toggle')->assertOk();

        $dashboard = $this->actingAs($owner)->get('/owner/dashboard');
        $dashboard->assertOk()
            ->assertSee('Dr. Active')
            ->assertSee('/vets/'.$activeVet->id)
            ->assertSee('Book')
            ->assertSee('Dr. Expired')
            ->assertSee('Dr. Suspended')
            ->assertSee('Unavailable');

        // Clock passes Dr. Active's expiry: becomes Unavailable live with zero cron jobs
        Carbon::setTestNow('2026-12-30 10:00:00');
        $afterExpiry = $this->actingAs($owner)->get('/owner/dashboard');
        $afterExpiry->assertOk()
            ->assertSee('Dr. Active')
            ->assertDontSee('Available');
    }

    public function test_vet_listing_page_derives_trial_active_and_expired_status_live_via_wall_clock(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $vetUser = User::create([
            'name' => 'Dr. Rafiqul Islam',
            'email' => 'rafiq@example.com',
            'district' => 'Sylhet',
            'role' => 'vet',
            'password' => 'password',
        ]);
        VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Sylhet Paws Health Point',
            'district' => 'Sylhet',
            'thana_area' => 'Zindabazar',
            'clinic_address' => 'East Zindabazar Main Road',
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'trial',
            'listing_expires_at' => Carbon::parse('2027-01-05 10:00:00'),
        ]);

        // Role isolation
        $this->get('/vet/listing')->assertRedirect('/login');
        $this->actingAs($owner)->get('/vet/listing')->assertForbidden();
        $this->actingAs($admin)->get('/vet/listing')->assertForbidden();

        // Trial active: 20 days remaining
        $this->actingAs($vetUser)
            ->get('/vet/listing')
            ->assertOk()
            ->assertSee('Trial')
            ->assertSee('20 days remaining')
            ->assertSee('৳1,000')
            ->assertSee('No listing payments recorded yet');

        // Advance clock past expiry without touching DB
        Carbon::setTestNow('2027-01-06 10:00:00');

        $this->actingAs($vetUser)
            ->get('/vet/listing')
            ->assertOk()
            ->assertSee('Expired')
            ->assertSee('Hidden from Search');
    }

    public function test_vet_listing_renewal_stacks_when_unexpired_and_starts_fresh_when_expired_restoring_directory_visibility(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $vetUser = User::create([
            'name' => 'Dr. Nusrat Jahan',
            'email' => 'nusrat@example.com',
            'district' => 'Chattogram',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vet = VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Khulshi Vet Diagnostic Clinic',
            'district' => 'Chattogram',
            'thana_area' => 'Khulshi',
            'clinic_address' => 'South Khulshi Road 2',
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'trial',
            'listing_expires_at' => Carbon::parse('2026-12-26 10:00:00'),
        ]);
        $vet->syncAcceptedSpecies(['Cat']);

        // Cross-role isolation
        $this->actingAs($owner)->post('/vet/listing/renew', ['payment_method' => 'bKash'])->assertForbidden();
        $this->actingAs($admin)->post('/vet/listing/renew', ['payment_method' => 'bKash'])->assertForbidden();

        // Invalid payment method rejected
        $this->actingAs($vetUser)
            ->post('/vet/listing/renew', ['payment_method' => 'Cash'])
            ->assertSessionHasErrors('payment_method');

        $this->assertDatabaseCount('vet_listing_payments', 0);

        // Stacking renewal while Trial is still unexpired (+10d -> +40d)
        $this->actingAs($vetUser)
            ->post('/vet/listing/renew', ['payment_method' => 'bKash'])
            ->assertRedirect(route('vet.listing'));

        $vet->refresh();
        $this->assertSame('paid', $vet->listing_plan_type);
        $this->assertSame('Active', $vet->listingPlanStatus());
        $this->assertSame('2027-01-25 10:00:00', $vet->listing_expires_at->format('Y-m-d H:i:s'));

        $this->assertDatabaseHas('vet_listing_payments', [
            'vet_profile_id' => $vet->id,
            'entry_type' => 'renewal',
            'amount_bdt' => 1000,
            'days_added' => 30,
            'payment_method' => 'bKash',
            'period_starts_at' => '2026-12-26 10:00:00',
            'period_ends_at' => '2027-01-25 10:00:00',
        ]);

        // Advance clock past expiry: hidden from public directory search
        Carbon::setTestNow('2027-02-05 10:00:00');
        Auth::logout();

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Dr. Nusrat Jahan')
            ->assertDontSee('Khulshi Vet Diagnostic Clinic');

        $this->actingAs($vetUser)
            ->get('/vet/listing')
            ->assertOk()
            ->assertSee('Expired');

        // Renewing after expiry starts fresh from NOW + 30 days (not stacked on Jan 25)
        $this->actingAs($vetUser)
            ->post('/vet/listing/renew', ['payment_method' => 'Nagad'])
            ->assertRedirect(route('vet.listing'));

        $vet->refresh();
        $this->assertSame('Active', $vet->listingPlanStatus());
        $this->assertSame('2027-03-07 10:00:00', $vet->listing_expires_at->format('Y-m-d H:i:s'));

        $this->assertDatabaseCount('vet_listing_payments', 2);
        $this->assertDatabaseHas('vet_listing_payments', [
            'vet_profile_id' => $vet->id,
            'entry_type' => 'renewal',
            'amount_bdt' => 1000,
            'days_added' => 30,
            'payment_method' => 'Nagad',
            'period_starts_at' => '2027-02-05 10:00:00',
            'period_ends_at' => '2027-03-07 10:00:00',
        ]);

        $this->actingAs($vetUser)
            ->get('/vet/listing')
            ->assertOk()
            ->assertSee('bKash')
            ->assertSee('Nagad')
            ->assertSee('30 days remaining');

        // Immediately restored to public directory search
        Auth::logout();
        $this->get('/')
            ->assertOk()
            ->assertSee('Dr. Nusrat Jahan')
            ->assertSee('Khulshi Vet Diagnostic Clinic');
    }
}
