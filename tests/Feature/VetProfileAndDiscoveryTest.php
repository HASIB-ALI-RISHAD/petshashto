<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Pet;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VetProfileAndDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function tinyPngUpload(string $name = 'vet.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    public function test_vet_can_update_clinic_schedule_services_species_and_portrait(): void
    {
        Storage::fake('public');

        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'district' => 'Dhaka',
            'role' => 'vet',
            'password' => 'password',
        ]);
        $vet = VetProfile::create([
            'user_id' => $vetUser->id,
            'clinic_name' => 'Old Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 1',
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'trial',
            'listing_expires_at' => now()->addDays(25),
        ]);
        $vet->syncAcceptedSpecies(['Cat']);

        $this->actingAs($vetUser);

        $response = $this->put('/vet/settings', [
            'degree' => 'DVM, MS',
            'specialty' => 'Feline Medicine',
            'bio' => 'Dedicated cat and dog practitioner.',
            'clinic_name' => 'Dhanmondi Atelier Vet',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'clinic_address' => 'Road 11, Banani, Dhaka',
            'offers_clinic' => '1',
            'clinic_fee' => 650,
            'offers_online' => '1',
            'online_fee' => 450,
            'offers_home_visit' => '1',
            'home_visit_fee' => 1500,
            'accepted_species' => ['Cat', 'Dog'],
            'clinic_services' => ['Wellness Exam', 'Vaccination'],
            'available_days' => ['Sat', 'Sun', 'Tue'],
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 5,
            'photo' => $this->tinyPngUpload('dr.png'),
        ]);

        $response->assertRedirect(route('vet.settings'));
        $vet->refresh();

        $this->assertSame('Dhanmondi Atelier Vet', $vet->clinic_name);
        $this->assertSame(5, (int) $vet->slots_per_window);
        $this->assertSame(['Morning (10AM-1PM)', 'Evening (5PM-9PM)'], $vet->timeWindowsList());
        $this->assertSame(['Cat', 'Dog'], $vet->speciesList());
        $this->assertSame(['Wellness Exam', 'Vaccination'], $vet->servicesList());
        Storage::disk('public')->assertExists($vet->photo_path);
    }

    public function test_public_directory_filters_and_hides_expired_or_suspended_vets(): void
    {
        $activeVetUser = User::create(['name' => 'Dr. Active', 'email' => 'active@example.com', 'role' => 'vet', 'password' => 'password']);
        $activeVet = VetProfile::create([
            'user_id' => $activeVetUser->id,
            'clinic_name' => 'Gulshan Exotic Care',
            'district' => 'Dhaka',
            'thana_area' => 'Gulshan',
            'clinic_address' => 'Road 71, Gulshan',
            'offers_clinic' => true,
            'clinic_fee' => 700,
            'offers_online' => true,
            'online_fee' => 500,
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(15),
        ]);
        $activeVet->syncAcceptedSpecies(['Rabbit/Exotic']);
        $activeVet->syncClinicServices(['Avian / Exotic Care']);

        $expiredUser = User::create(['name' => 'Dr. Expired', 'email' => 'expired@example.com', 'role' => 'vet', 'password' => 'password']);
        $expiredVet = VetProfile::create([
            'user_id' => $expiredUser->id,
            'clinic_name' => 'Expired Clinic',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 2',
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'trial',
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
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(15),
        ]);
        $suspendedVet->syncAcceptedSpecies(['Cat']);

        $home = $this->get('/');
        $home->assertOk()
            ->assertSee('Dr. Active')
            ->assertDontSee('Dr. Expired')
            ->assertDontSee('Dr. Suspended');

        // Filter match & mismatch
        $this->get('/?district=Dhaka&species=Rabbit%2FExotic&service=Avian+%2F+Exotic+Care')
            ->assertOk()
            ->assertSee('Dr. Active');

        $this->get('/?species=Bird')
            ->assertOk()
            ->assertDontSee('Dr. Active');

        // Public profile pages: active vs unavailable banner
        $this->get('/vets/'.$activeVet->id)
            ->assertOk()
            ->assertSee('Sign In to Book')
            ->assertDontSee('Google Maps');

        $this->get('/vets/'.$expiredVet->id)
            ->assertOk()
            ->assertSee('Currently Not Accepting New Bookings');

        $this->get('/vets/'.$suspendedVet->id)
            ->assertOk()
            ->assertSee('Currently Not Accepting New Bookings');
    }

    public function test_database_seeder_renders_all_three_portals_and_public_directory(): void
    {
        $this->seed();

        $this->get('/')
            ->assertOk()
            ->assertSee('Dr. Mahmudul Hasan')
            ->assertSee('Dr. Farzana Karim')
            ->assertSee('Dr. Rafiqul Islam')
            ->assertDontSee('Dr. Nusrat Jahan')
            ->assertDontSee('Dr. Kamrul Islam');

        $owner = User::where('email', 'farhana@petshashto.bd')->firstOrFail();
        $vet = User::where('email', 'mahmud@petshashto.bd')->firstOrFail();
        $admin = User::where('email', 'admin@petshashto.bd')->firstOrFail();

        $milo = Pet::where('owner_id', $owner->id)->where('name', 'Milo')->firstOrFail();
        $bella = Pet::where('owner_id', $owner->id)->where('name', 'Bella')->firstOrFail();
        $firstInvoice = Invoice::where('invoice_no', 'INV-2026-0001')->firstOrFail();

        $this->actingAs($owner)->get('/owner/dashboard')->assertOk()->assertSee('Milo')->assertSee('Archived Pets (1)')->assertSee('Saved Veterinarians')->assertSee('Dr. Mahmudul Hasan');
        $this->actingAs($owner)->get('/owner/pets')->assertOk()->assertSee('Bella');
        $this->actingAs($owner)->get('/owner/pets/'.$milo->id)->assertOk()->assertSee('Logged by Dr. Mahmudul Hasan')->assertSee('Due in 8 days');
        $this->actingAs($owner)->get('/owner/pets/'.$bella->id)->assertOk()->assertSee('Overdue by 12 days');
        $this->actingAs($owner)->get('/owner/appointments')->assertOk()->assertSee('PS-MILO01');
        $this->actingAs($owner)->get('/invoices/'.$firstInvoice->id)->assertOk()->assertSee('INV-2026-0001');
        $this->actingAs($vet)->get('/vet/dashboard')->assertOk()->assertSee('Dhanmondi Pet Care');
        $this->actingAs($vet)->get('/vet/settings')->assertOk()->assertSee('Clinic & Schedule Settings');
        $this->actingAs($vet)->get('/vet/listing')->assertOk()->assertSee('bKash')->assertSee('Active');
        $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->assertSee('Dr. Kamrul Islam');
    }
}
