<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndRoleIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pet_parent_can_register_and_access_owner_dashboard(): void
    {
        $response = $this->post('/register', [
            'role' => 'owner',
            'name' => 'Nadia Sultana',
            'email' => 'nadia@example.com',
            'phone' => '+880 1711-000111',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'address' => 'Road 12, Banani',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $response->assertRedirect(route('owner.dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'nadia@example.com',
            'role' => 'owner',
        ]);
    }

    public function test_veterinarian_registers_with_immediate_30_day_free_trial_and_zero_kyc_gate(): void
    {
        $response = $this->post('/register', [
            'role' => 'vet',
            'name' => 'Dr. Tariq Hasan',
            'email' => 'tariq@example.com',
            'phone' => '+880 1811-222333',
            'district' => 'Dhaka',
            'thana_area' => 'Uttara',
            'degree' => 'DVM (BAU)',
            'specialty' => 'Small Animal Medicine',
            'clinic_name' => 'Uttara Companion Care',
            'clinic_address' => 'Sector 4, Road 7, Uttara, Dhaka',
            'clinic_fee' => 600,
            'online_fee' => 450,
            'accepted_species' => ['Cat', 'Dog'],
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $response->assertRedirect(route('vet.dashboard'));
        $this->assertAuthenticated();

        $vetUser = User::where('email', 'tariq@example.com')->firstOrFail();
        $profile = $vetUser->vetProfile;

        $this->assertNotNull($profile);
        $this->assertSame('trial', $profile->listing_plan_type);
        $this->assertSame(3, (int) $profile->slots_per_window);
        $this->assertFalse((bool) $profile->is_suspended);
        $this->assertTrue($profile->isAcceptingBookings());
        $this->assertDatabaseHas('vet_accepted_species', [
            'vet_profile_id' => $profile->id,
            'species' => 'Cat',
        ]);
    }

    public function test_login_honors_intended_redirect_and_role_isolation(): void
    {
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
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'trial',
            'listing_expires_at' => now()->addDays(20),
        ]);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        // Visiting login with ?redirect= sets intended destination
        $this->get('/login?redirect=/vets/'.$vetProfile->id)->assertOk();

        $loginResp = $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ]);
        $loginResp->assertRedirect('/vets/'.$vetProfile->id);

        // Cross-role isolation returns 403
        $this->actingAs($owner)->get('/vet/dashboard')->assertForbidden();
        $this->actingAs($owner)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($vetUser)->get('/owner/dashboard')->assertForbidden();
        $this->actingAs($vetUser)->get('/admin/dashboard')->assertForbidden();

        // Logout clears authentication
        $this->actingAs($owner)->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/owner/dashboard')->assertRedirect('/login');
    }

    public function test_removed_legacy_v1_routes_and_demo_login_return_404(): void
    {
        $this->get('/demo-login/owner')->assertNotFound();
        $this->post('/owner/care-pass/toggle')->assertNotFound();
        $this->post('/vet/profile/upgrade')->assertNotFound();
        $this->post('/admin/ai/summarize-tickets')->assertNotFound();
        $this->post('/admin/vets/1/verify')->assertNotFound();
        $this->post('/admin/vets/1/featured')->assertNotFound();
    }
}
