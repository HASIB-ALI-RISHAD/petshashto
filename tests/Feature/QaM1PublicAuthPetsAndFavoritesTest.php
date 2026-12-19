<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Pet;
use App\Models\PreventiveRecord;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QaM1PublicAuthPetsAndFavoritesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::listen(function (): void {});
        try {
            DB::connection()->getPdo()->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, false);
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    private function tinyPngUpload(string $name = 'pet.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    private function createVet(array $userOverrides = [], array $profileOverrides = [], array $species = ['Cat', 'Dog'], array $services = ['Wellness Exam']): VetProfile
    {
        static $seq = 1;
        $idx = $seq++;

        $user = User::create(array_merge([
            'name' => "Dr. Vet {$idx}",
            'email' => "vet{$idx}@example.com",
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'role' => 'vet',
            'password' => 'password',
        ], $userOverrides));

        $profile = VetProfile::create(array_merge([
            'user_id' => $user->id,
            'degree' => 'DVM',
            'specialty' => 'Small Animal Medicine',
            'clinic_name' => "Clinic {$idx}",
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => "Road {$idx}, Dhanmondi",
            'offers_clinic' => true,
            'clinic_fee' => 600,
            'offers_online' => true,
            'online_fee' => 450,
            'offers_home_visit' => false,
            'home_visit_fee' => 1200,
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu,Fri',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 3,
            'is_suspended' => false,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ], $profileOverrides));

        $profile->syncAcceptedSpecies($species);
        $profile->syncClinicServices($services);

        return $profile->fresh(['user', 'acceptedSpecies', 'clinicServices']);
    }

    private function createOwner(string $email = 'owner@example.com', string $name = 'Farhana Rahman'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'role' => 'owner',
            'password' => 'password',
        ]);
    }

    public function test_homepage_filters_all_four_sort_modes_empty_state_and_xss_escaping(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00'); // Wednesday

        $owner = $this->createOwner('reviewer@example.com');
        $pet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Male',
            'weight_kg' => 3.50,
        ]);

        // Vet 1: Highest Rating (5.0 avg, 1 review), High Fee (800), 2 slots today
        $vetAlpha = $this->createVet(
            ['name' => 'Dr. Alpha Rating'],
            [
                'clinic_name' => 'Alpha Clinic <script>alert("xss")</script>',
                'district' => 'Dhaka',
                'thana_area' => 'Dhanmondi',
                'specialty' => 'Feline Care',
                'offers_clinic' => true,
                'clinic_fee' => 800,
                'offers_online' => false,
                'offers_home_visit' => false,
                'available_windows' => ['Morning (10AM-1PM)'],
                'slots_per_window' => 2,
            ],
            ['Cat'],
            ['Vaccination']
        );

        // Vet 2: Lowest Fee (250 online), Rating (4.0 avg, 1 review), 1 slot today
        $vetBeta = $this->createVet(
            ['name' => 'Dr. Beta Budget'],
            [
                'clinic_name' => 'Beta Home Clinic',
                'district' => 'Dhaka',
                'thana_area' => 'Gulshan',
                'specialty' => 'Canine Orthopedics',
                'offers_clinic' => true,
                'clinic_fee' => 500,
                'offers_online' => true,
                'online_fee' => 250,
                'offers_home_visit' => true,
                'home_visit_fee' => 1100,
                'available_windows' => ['Morning (10AM-1PM)'],
                'slots_per_window' => 1,
            ],
            ['Dog'],
            ['Dental Care']
        );

        // Vet 3: Most Reviewed (3 reviews, avg 3.0), Most Available Today (6 slots today), Mid Fee (400)
        $vetGamma = $this->createVet(
            ['name' => 'Dr. Gamma Popular'],
            [
                'clinic_name' => 'Gamma Chattogram Practice',
                'district' => 'Chattogram',
                'thana_area' => 'Khulshi',
                'specialty' => 'Avian Medicine',
                'offers_clinic' => true,
                'clinic_fee' => 400,
                'offers_online' => false,
                'offers_home_visit' => false,
                'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
                'slots_per_window' => 3,
            ],
            ['Bird'],
            ['Avian / Exotic Care']
        );

        Appointment::create([
            'booking_code' => 'PS-QA001',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetAlpha->user_id,
            'consult_mode' => 'clinic',
            'appointment_date' => '2026-12-10',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup',
            'status' => 'completed',
            'rating' => 5,
            'reviewed_at' => now()->subDays(5),
        ]);

        Appointment::create([
            'booking_code' => 'PS-QA002',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetBeta->user_id,
            'consult_mode' => 'online',
            'appointment_date' => '2026-12-11',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup',
            'status' => 'completed',
            'rating' => 4,
            'reviewed_at' => now()->subDays(4),
        ]);

        foreach ([1, 2, 3] as $i) {
            Appointment::create([
                'booking_code' => "PS-QAG{$i}",
                'pet_id' => $pet->id,
                'owner_id' => $owner->id,
                'vet_id' => $vetGamma->user_id,
                'consult_mode' => 'clinic',
                'appointment_date' => '2026-12-0'.$i,
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'Checkup',
                'status' => 'completed',
                'rating' => 3,
                'reviewed_at' => now()->subDays($i),
            ]);
        }

        // /vets redirects to /#directory
        $this->get('/vets')->assertRedirect('/#directory');

        // Default sort (rating): Alpha (5.0) -> Beta (4.0) -> Gamma (3.0)
        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Alpha Rating', 'Dr. Beta Budget', 'Dr. Gamma Popular'])
            ->assertDontSee('<script>alert("xss")</script>', false);

        // Sort: lowest_fee -> Beta (250) -> Gamma (400) -> Alpha (800)
        $this->get('/?sort=lowest_fee')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Beta Budget', 'Dr. Gamma Popular', 'Dr. Alpha Rating']);

        // Sort: most_reviewed -> Gamma (3) -> Alpha (1, 5.0) -> Beta (1, 4.0)
        $this->get('/?sort=most_reviewed')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Gamma Popular', 'Dr. Alpha Rating', 'Dr. Beta Budget']);

        // Sort: available_today -> Gamma (6) -> Alpha (2) -> Beta (1)
        $this->get('/?sort=available_today')
            ->assertOk()
            ->assertSeeInOrder(['Dr. Gamma Popular', 'Dr. Alpha Rating', 'Dr. Beta Budget']);

        // Individual filters
        $this->get('/?district=Chattogram&thana_area=Khulshi')
            ->assertOk()
            ->assertSee('Dr. Gamma Popular')
            ->assertDontSee('Dr. Alpha Rating');

        $this->get('/?mode=home')
            ->assertOk()
            ->assertSee('Dr. Beta Budget')
            ->assertDontSee('Dr. Alpha Rating')
            ->assertDontSee('Dr. Gamma Popular');

        $this->get('/?species=Bird&service=Avian+%2F+Exotic+Care')
            ->assertOk()
            ->assertSee('Dr. Gamma Popular')
            ->assertDontSee('Dr. Beta Budget');

        $this->get('/?q=Orthopedics')
            ->assertOk()
            ->assertSee('Dr. Beta Budget')
            ->assertDontSee('Dr. Alpha Rating');

        // Empty state
        $this->get('/?district=Sylhet')
            ->assertOk()
            ->assertSee('No active Veterinarians match the selected filters right now.');

        // Invalid filter values degrade gracefully without 500
        $this->get('/?sort=nonexistent&species=Dragon&mode=teleport&service=Spa')
            ->assertOk()
            ->assertSee('Dr. Alpha Rating');

        // XSS payload in keyword query q is safely escaped
        $xss = '"><script>alert("q_xss")</script>';
        $this->get('/?q='.urlencode($xss))
            ->assertOk()
            ->assertDontSee('<script>alert("q_xss")</script>', false);
    }

    public function test_homepage_login_and_pet_show_handle_array_query_parameters_without_500(): void
    {
        $owner = $this->createOwner('arr@example.com');
        $pet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Male',
            'weight_kg' => 3.50,
        ]);

        // Array query params must not trigger PHP "Array to string conversion" or TypeError (500)
        $this->get('/?q[]=foo&district[]=Dhaka&thana_area[]=Dhanmondi&species[]=Cat&mode[]=clinic&service[]=Vaccination&sort[]=rating')
            ->assertOk();

        $this->get('/login?redirect[]=evil')
            ->assertOk();

        $this->actingAs($owner)
            ->get('/owner/pets/'.$pet->id.'?timeline[]=all')
            ->assertOk();
    }

    public function test_public_vet_profile_banners_guest_intended_redirect_and_non_owner_notice(): void
    {
        $activeVet = $this->createVet(['name' => 'Dr. Active Public'], ['listing_expires_at' => now()->addDays(15)]);
        $expiredVet = $this->createVet(['name' => 'Dr. Expired Public'], ['listing_expires_at' => now()->subDay()]);
        $suspendedVet = $this->createVet(['name' => 'Dr. Suspended Public'], ['is_suspended' => true, 'listing_expires_at' => now()->addDays(15)]);

        $owner = $this->createOwner('booker@example.com');
        $admin = User::create([
            'name' => 'Platform Admin',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'password' => 'password',
        ]);

        // 404 on invalid/non-numeric vet id
        $this->get('/vets/999999')->assertNotFound();
        $this->get('/vets/not-an-id')->assertNotFound();

        // Active vet profile for guest, non-owner, and owner
        $this->get('/vets/'.$activeVet->id)
            ->assertOk()
            ->assertSee('Sign In to Book')
            ->assertSee('/login?redirect='.urlencode('/owner/book/'.$activeVet->id));

        $this->actingAs($activeVet->user)
            ->get('/vets/'.$activeVet->id)
            ->assertOk()
            ->assertSee('Pet Parent Account Required to Book');

        $this->actingAs($admin)
            ->get('/vets/'.$activeVet->id)
            ->assertOk()
            ->assertSee('Pet Parent Account Required to Book');

        $this->actingAs($owner)
            ->get('/vets/'.$activeVet->id)
            ->assertOk()
            ->assertSee('Book Appointment');

        // Expired & Suspended banners
        $this->get('/vets/'.$expiredVet->id)
            ->assertOk()
            ->assertSee('Currently Not Accepting New Bookings');

        $this->get('/vets/'.$suspendedVet->id)
            ->assertOk()
            ->assertSee('Currently Not Accepting New Bookings');

        // Guest Sign In -> intended redirect to booking page
        auth()->logout();
        $this->get('/login?redirect=/owner/book/'.$activeVet->id)->assertOk();
        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect('/owner/book/'.$activeVet->id);

        // Open-redirect attempts must be ignored
        auth()->logout();
        $this->get('/login?redirect=//evil.example')->assertOk();
        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect(route('owner.dashboard'));

        auth()->logout();
        $this->get('/login?redirect=https://evil.example/phish')->assertOk();
        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect(route('owner.dashboard'));
    }

    public function test_auth_login_failures_and_register_validation_including_thana_district_matching(): void
    {
        $owner = $this->createOwner('valid@example.com');

        // Wrong password
        $this->from('/login')
            ->post('/login', ['email' => $owner->email, 'password' => 'wrong-pass'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Reject role=admin registration
        $this->post('/register', [
            'role' => 'admin',
            'name' => 'Rogue Admin',
            'email' => 'rogue@example.com',
            'district' => 'Dhaka',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertSessionHasErrors('role');

        // Reject short/mismatched password
        $this->post('/register', [
            'role' => 'owner',
            'name' => 'Short Pass',
            'email' => 'short@example.com',
            'district' => 'Dhaka',
            'password' => '1234567',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors('password');

        // Reject vet with missing accepted_species or invalid fee bounds
        $this->post('/register', [
            'role' => 'vet',
            'name' => 'Dr. Invalid Fees',
            'email' => 'invalidfees@example.com',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'degree' => 'DVM',
            'specialty' => 'General',
            'clinic_name' => 'Clinic',
            'clinic_address' => 'Road 1',
            'clinic_fee' => -10,
            'online_fee' => 50001,
            'accepted_species' => [],
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertSessionHasErrors(['clinic_fee', 'online_fee', 'accepted_species']);

        // Reject vet registration where thana_area does NOT belong to selected district
        $this->post('/register', [
            'role' => 'vet',
            'name' => 'Dr. Mismatch Thana',
            'email' => 'mismatchvet@example.com',
            'district' => 'Dhaka',
            'thana_area' => 'Khulshi', // Chattogram thana, invalid for Dhaka
            'degree' => 'DVM',
            'specialty' => 'General',
            'clinic_name' => 'Mismatch Clinic',
            'clinic_address' => 'Road 1',
            'clinic_fee' => 500,
            'online_fee' => 400,
            'accepted_species' => ['Cat'],
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertSessionHasErrors('thana_area');

        // Reject owner registration with non-empty mismatched thana_area
        $this->post('/register', [
            'role' => 'owner',
            'name' => 'Owner Mismatch Thana',
            'email' => 'mismatchowner@example.com',
            'district' => 'Dhaka',
            'thana_area' => 'Zindabazar', // Sylhet thana, invalid for Dhaka
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertSessionHasErrors('thana_area');

        // Allow owner registration with blank thana_area (optional for Pet Parent)
        $this->post('/register', [
            'role' => 'owner',
            'name' => 'Owner Blank Thana',
            'email' => 'blankthana@example.com',
            'district' => 'Dhaka',
            'thana_area' => '',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertRedirect(route('owner.dashboard'));
    }

    public function test_auth_register_concurrent_duplicate_email_race_returns_validation_error_without_500(): void
    {
        $injected = false;
        DB::listen(function ($query) use (&$injected): void {
            if (! $injected
                && str_contains($query->sql, 'from "users"')
                && str_contains($query->sql, '"email"')
            ) {
                $injected = true;
                DB::table('users')->insert([
                    'name' => 'Concurrent First',
                    'email' => 'race-email@example.com',
                    'district' => 'Dhaka',
                    'role' => 'owner',
                    'password' => bcrypt('secret1234'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $response = $this->from('/register')->post('/register', [
            'role' => 'owner',
            'name' => 'Concurrent Second',
            'email' => 'race-email@example.com',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $this->assertTrue($injected, 'Expected DB listener to simulate concurrent email insert.');
        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_pet_passport_validation_boundaries_invalid_photo_mime_and_xss_escaping(): void
    {
        Storage::fake('public');
        Carbon::setTestNow('2026-12-16 10:00:00');

        $owner = $this->createOwner('petbounds@example.com');
        $this->actingAs($owner);

        // Reject future DOB, out-of-range weight_kg & age_months, invalid MIME photo
        $this->post('/owner/pets', [
            'name' => 'Bad Bounds',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'dob' => '2026-12-17',
            'age_months' => 361,
            'gender' => 'Male',
            'weight_kg' => '0.04',
            'photo' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors(['dob', 'age_months', 'weight_kg', 'photo']);

        $this->post('/owner/pets', [
            'name' => 'Bad Bounds Upper',
            'species' => 'Dog',
            'breed' => 'Spitz',
            'dob' => '2026-12-16',
            'age_months' => -1,
            'gender' => 'Female',
            'weight_kg' => '150.01',
            'photo' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['age_months', 'weight_kg', 'photo']);

        // Exact lower & upper valid boundaries + XSS payload in name/allergies
        $this->post('/owner/pets', [
            'name' => 'Milo <script>alert("pet")</script>',
            'species' => 'Bird',
            'breed' => 'Budgie',
            'dob' => '2026-12-16',
            'age_months' => 0,
            'gender' => 'Male',
            'weight_kg' => '0.05',
            'allergies' => '   ',
            'microchip_no' => '   ',
            'photo' => $this->tinyPngUpload('valid.png'),
        ])->assertRedirect();

        $pet = Pet::where('owner_id', $owner->id)->firstOrFail();
        $this->assertNull($pet->allergies);
        $this->assertNull($pet->microchip_no);

        $this->get('/owner/pets')
            ->assertOk()
            ->assertDontSee('<script>alert("pet")</script>', false);

        $this->get('/owner/pets/'.$pet->id)
            ->assertOk()
            ->assertDontSee('<script>alert("pet")</script>', false);

        // Max valid boundaries (age_months = 360, weight_kg = 150)
        $this->put('/owner/pets/'.$pet->id, [
            'name' => 'Giant Tortoise',
            'species' => 'Rabbit/Exotic',
            'breed' => 'Sulcata',
            'dob' => '1996-12-16',
            'age_months' => 360,
            'gender' => 'Female',
            'weight_kg' => '150',
            'allergies' => '<img src=x onerror=alert(1)>',
        ])->assertRedirect(route('owner.pets.show', $pet));

        $this->get('/owner/pets/'.$pet->id)
            ->assertOk()
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_pet_restore_non_numeric_id_and_cross_owner_guards(): void
    {
        $ownerA = $this->createOwner('restore-a@example.com');
        $ownerB = $this->createOwner('restore-b@example.com');

        $activePet = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Active Cat',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Male',
            'weight_kg' => 3.50,
        ]);

        $archivedPet = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Archived Dog',
            'species' => 'Dog',
            'breed' => 'Deshi',
            'age_months' => 18,
            'gender' => 'Female',
            'weight_kg' => 8.00,
        ]);
        $archivedPet->delete();

        $this->actingAs($ownerA);

        // Non-numeric {pet} must return 404, NOT 500 TypeError
        $this->post('/owner/pets/abc/restore')->assertNotFound();

        // Missing or active pet returns 404
        $this->post('/owner/pets/999999/restore')->assertNotFound();
        $this->post('/owner/pets/'.$activePet->id.'/restore')->assertNotFound();

        // Cross-owner restore returns 403
        $this->actingAs($ownerB)
            ->post('/owner/pets/'.$archivedPet->id.'/restore')
            ->assertForbidden();
    }

    public function test_owner_authorization_checks_succeed_when_pdo_stringifies_integer_columns(): void
    {
        $owner = $this->createOwner('pdo-str@example.com');
        $pet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Stringified Pet',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 10,
            'gender' => 'Male',
            'weight_kg' => 3.00,
        ]);
        $record = PreventiveRecord::create([
            'pet_id' => $pet->id,
            'vet_id' => null,
            'item_name' => 'Nobivac',
            'care_type' => 'Vaccine',
            'administered_date' => now()->subMonth()->toDateString(),
            'next_due_date' => now()->addMonths(11)->toDateString(),
        ]);

        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);

        try {
            $this->actingAs($owner);

            $this->get('/owner/pets/'.$pet->id)->assertOk();

            $this->put('/owner/pets/'.$pet->id, [
                'name' => 'Stringified Pet Updated',
                'species' => 'Cat',
                'breed' => 'Deshi',
                'age_months' => 11,
                'gender' => 'Male',
                'weight_kg' => 3.10,
            ])->assertRedirect(route('owner.pets.show', $pet));

            $this->post('/owner/pets/'.$pet->id.'/preventive-records', [
                'care_type' => 'Deworming',
                'item_name' => 'Drontal',
                'administered_date' => now()->subDays(5)->toDateString(),
                'next_due_date' => now()->addDays(85)->toDateString(),
            ])->assertRedirect(route('owner.pets.show', $pet));

            $this->put('/owner/preventive-records/'.$record->id, [
                'care_type' => 'Vaccine',
                'item_name' => 'Nobivac Updated',
                'administered_date' => now()->subMonth()->toDateString(),
                'next_due_date' => now()->addMonths(10)->toDateString(),
            ])->assertRedirect(route('owner.pets.show', $pet));

            $this->delete('/owner/preventive-records/'.$record->id)
                ->assertRedirect(route('owner.pets.show', $pet));

            $this->delete('/owner/pets/'.$pet->id, ['archive' => '1'])
                ->assertRedirect(route('owner.pets.index'));

            $this->post('/owner/pets/'.$pet->id.'/restore')
                ->assertRedirect(route('owner.pets.index'));
        } finally {
            $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, false);
        }
    }

    public function test_preventive_record_date_boundaries_and_xss_escaping(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $owner = $this->createOwner('prev@example.com');
        $pet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Kitty',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Female',
            'weight_kg' => 2.50,
        ]);

        $this->actingAs($owner);

        // Future administered_date rejected
        $this->post('/owner/pets/'.$pet->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Rabies',
            'administered_date' => '2026-12-17',
            'next_due_date' => '2027-12-17',
        ])->assertSessionHasErrors('administered_date');

        // next_due_date == administered_date == today is valid
        $this->post('/owner/pets/'.$pet->id.'/preventive-records', [
            'care_type' => 'Flea/Tick',
            'item_name' => '<script>alert("rx")</script> Frontline',
            'administered_date' => '2026-12-16',
            'next_due_date' => '2026-12-16',
            'notes' => '<img src=x onerror=alert(9)>',
        ])->assertRedirect(route('owner.pets.show', $pet));

        $this->get('/owner/pets/'.$pet->id)
            ->assertOk()
            ->assertSee('Due today')
            ->assertDontSee('<script>alert("rx")</script>', false)
            ->assertDontSee('<img src=x onerror=alert(9)>', false);
    }

    public function test_favorite_toggle_concurrent_insert_race_resolves_cleanly_without_500(): void
    {
        $owner = $this->createOwner('favrace@example.com');
        $vet = $this->createVet(['name' => 'Dr. Race Target']);

        $injected = false;
        DB::listen(function ($query) use (&$injected, $owner, $vet): void {
            if (! $injected
                && str_contains($query->sql, 'from "favorite_vets"')
                && str_contains(strtolower($query->sql), 'select')
            ) {
                $injected = true;
                DB::table('favorite_vets')->insert([
                    'user_id' => $owner->id,
                    'vet_profile_id' => $vet->id,
                    'created_at' => now(),
                ]);
            }
        });

        $response = $this->actingAs($owner)
            ->postJson('/owner/favorites/'.$vet->id.'/toggle');

        $this->assertTrue($injected, 'Expected DB listener to simulate concurrent favorite_vets insert.');
        $response->assertOk()->assertExactJson(['saved' => true]);
        $this->assertDatabaseHas('favorite_vets', [
            'user_id' => $owner->id,
            'vet_profile_id' => $vet->id,
        ]);

        // Subsequent sequential burst remains clean and idempotent in alternating states
        $this->actingAs($owner)->postJson('/owner/favorites/'.$vet->id.'/toggle')->assertOk()->assertExactJson(['saved' => false]);
        $this->actingAs($owner)->postJson('/owner/favorites/'.$vet->id.'/toggle')->assertOk()->assertExactJson(['saved' => true]);
        $this->actingAs($owner)->postJson('/owner/favorites/'.$vet->id.'/toggle')->assertOk()->assertExactJson(['saved' => false]);
    }

    public function test_homepage_directory_query_count_remains_constant_without_n_plus_one(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->createVet(
                ['name' => "Dr. Scale {$i}", 'email' => "scale{$i}@example.com"],
                ['clinic_name' => "Scale Clinic {$i}"],
                ['Cat', 'Dog'],
                ['Wellness Exam', 'Vaccination']
            );
        }

        $owner = $this->createOwner('scaleowner@example.com');
        $this->actingAs($owner);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/')->assertOk()->assertSee('Dr. Scale 12');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // With eager loading + bulk aggregate queries, 12 vets should execute well under 15 queries
        $this->assertLessThanOrEqual(12, count($queries), 'Unexpected N+1 queries detected on homepage directory.');
    }
}
