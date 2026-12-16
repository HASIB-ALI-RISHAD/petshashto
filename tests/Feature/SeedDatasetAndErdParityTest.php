<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PromoCode;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\VetProfile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeedDatasetAndErdParityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_database_seeder_populates_complete_contradiction_free_cse391_dataset_with_zero_legacy_terms(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));

        $this->seed(DatabaseSeeder::class);

        // Exact table counts across the 16 domain tables
        $this->assertSame(8, User::query()->count());
        $this->assertSame(1, User::query()->where('role', 'admin')->count());
        $this->assertSame(2, User::query()->where('role', 'owner')->count());
        $this->assertSame(5, User::query()->where('role', 'vet')->count());

        $this->assertSame(5, Pet::withTrashed()->count());
        $this->assertSame(4, Pet::query()->count());
        $this->assertSame(1, Pet::onlyTrashed()->count());

        $this->assertSame(5, VetProfile::query()->count());
        $this->assertSame(3, VetProfile::query()->discoverable()->count());
        $this->assertSame(2, DB::table('favorite_vets')->count());
        $this->assertSame(2, DB::table('vet_listing_payments')->count());
        $this->assertSame(3, PromoCode::query()->count());
        $this->assertSame(10, Appointment::query()->count());
        $this->assertSame(10, DB::table('invoices')->count());
        $this->assertSame(1, DB::table('promo_code_redemptions')->count());
        $this->assertSame(5, MedicalRecord::query()->count());
        $this->assertSame(5, DB::table('care_plan_tasks')->count());
        $this->assertSame(5, DB::table('care_plan_checkoffs')->count());
        $this->assertSame(2, DB::table('preventive_records')->count());
        $this->assertSame(2, SupportTicket::query()->count());

        // Zero binary image files required on disk
        $this->assertSame(0, Pet::withTrashed()->whereNotNull('photo_path')->count());
        $this->assertSame(0, VetProfile::query()->whereNotNull('photo_path')->count());

        // Verify all 5 vet states & seeded Dhaka / Sylhet / Chattogram coverage
        $seededDistricts = VetProfile::query()->pluck('district')->all();
        $this->assertContains('Dhaka', $seededDistricts);
        $this->assertContains('Sylhet', $seededDistricts);
        $this->assertContains('Chattogram', $seededDistricts);

        $mahmud = User::where('email', 'mahmud@petshashto.bd')->firstOrFail()->vetProfile;
        $farzana = User::where('email', 'farzana@petshashto.bd')->firstOrFail()->vetProfile;
        $rafiq = User::where('email', 'rafiq@petshashto.bd')->firstOrFail()->vetProfile;
        $nusrat = User::where('email', 'nusrat@petshashto.bd')->firstOrFail()->vetProfile;
        $kamrul = User::where('email', 'kamrul@petshashto.bd')->firstOrFail()->vetProfile;

        $this->assertSame('Active', $mahmud->listingStatus());
        $this->assertSame('Active', $farzana->listingStatus());
        $this->assertSame('Trial', $rafiq->listingStatus());
        $this->assertSame('Expired', $nusrat->listingStatus());
        $this->assertSame('Suspended', $kamrul->listingStatus());

        // Verify Bella's < 24h amendable Rx and active Follow-Up Reminder Banner (no newer Appointment)
        $bella = Pet::where('name', 'Bella')->firstOrFail();
        $bellaBanner = $bella->activeFollowUpReminder();
        $this->assertNotNull($bellaBanner);
        $this->assertTrue($bellaBanner['record']->isAmendable());

        // Verify Milo's weight trend, active Care Plan partial checkoffs, and CRITICAL today visit
        $milo = Pet::where('name', 'Milo')->firstOrFail();
        $this->assertCount(2, $milo->weightTrendPoints());
        $this->assertDatabaseHas('appointments', [
            'booking_code' => 'PS-MILO01',
            'triage_level' => 'CRITICAL',
            'status' => 'confirmed',
        ]);

        // Verify Rex's unreviewed visit, PAWS50 Tele-Vet Appointment, no-show, Coco's expired-vet visit, and 2 open tickets
        $this->assertDatabaseHas('appointments', ['booking_code' => 'PS-REX01', 'status' => 'completed', 'rating' => null]);
        $this->assertDatabaseHas('appointments', ['booking_code' => 'PS-REX03', 'status' => 'confirmed', 'consult_mode' => 'online']);
        $this->assertDatabaseHas('appointments', ['booking_code' => 'PS-REX00', 'status' => 'no_show']);
        $this->assertDatabaseHas('appointments', ['booking_code' => 'PS-COCO02', 'status' => 'confirmed', 'vet_id' => $nusrat->user_id]);
        $this->assertDatabaseHas('support_tickets', ['ticket_code' => 'TKT-1042A', 'status' => 'open']);
        $this->assertDatabaseHas('support_tickets', ['ticket_code' => 'TKT-2088B', 'status' => 'open']);

        // Confirm zero legacy BVC / chamber / Care Pass / Featured Pro strings across seeded text & rendered pages
        $admin = User::where('email', 'admin@petshashto.bd')->firstOrFail();
        $farhana = User::where('email', 'farhana@petshashto.bd')->firstOrFail();

        $pages = [
            $this->get('/')->getContent(),
            $this->actingAs($farhana)->get('/owner/dashboard')->getContent(),
            $this->actingAs($mahmud->user)->get('/vet/dashboard')->getContent(),
            $this->actingAs($admin)->get('/admin/dashboard')->getContent(),
            $this->actingAs($admin)->get('/admin/tickets')->getContent(),
        ];

        foreach ($pages as $html) {
            $plainText = strip_tags((string) $html);
            $this->assertDoesNotMatchRegularExpression('/\b(bvc|chamber)\b|care\s+pass|featured\s+pro/i', $plainText);
        }
    }

    public function test_schema_dbml_defines_all_16_domain_tables_4_table_groups_and_fk_delete_rules(): void
    {
        $dbmlPath = base_path('docs/schema.dbml');
        $this->assertFileExists($dbmlPath);
        $dbml = (string) file_get_contents($dbmlPath);

        $this->assertStringContainsString('16 Domain Tables', $dbml);

        foreach ([
            'TableGroup accounts_and_pets',
            'TableGroup vet_directory',
            'TableGroup bookings_and_monetization',
            'TableGroup clinical_and_support',
        ] as $group) {
            $this->assertStringContainsString($group, $dbml);
        }

        foreach ([
            'users',
            'pets',
            'vet_profiles',
            'vet_accepted_species',
            'vet_clinic_services',
            'favorite_vets',
            'vet_listing_payments',
            'promo_codes',
            'appointments',
            'invoices',
            'promo_code_redemptions',
            'medical_records',
            'care_plan_tasks',
            'care_plan_checkoffs',
            'preventive_records',
            'support_tickets',
        ] as $table) {
            $this->assertStringContainsString("Table {$table} {", $dbml);
        }

        // Key indexes & FK delete rules mirrored from migrations
        $this->assertStringContainsString('(owner_id, deleted_at)', $dbml);
        $this->assertStringContainsString('(is_suspended, listing_expires_at, district, thana_area)', $dbml);
        $this->assertStringContainsString('Ref: appointments.pet_id > pets.id [delete: restrict]', $dbml);
        $this->assertStringContainsString('Ref: care_plan_checkoffs.care_plan_task_id > care_plan_tasks.id [delete: cascade]', $dbml);
        $this->assertStringContainsString('Ref: support_tickets.user_id > users.id [delete: restrict]', $dbml);
        $this->assertStringContainsString('Ref: support_tickets.appointment_id > appointments.id [delete: set null]', $dbml);
    }

    public function test_seeder_keeps_bella_appointment_date_consistent_with_vet_signed_at_before_10am(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 02:00:00'));

        $this->seed(DatabaseSeeder::class);

        $bellaAppt = Appointment::where('booking_code', 'PS-BELA01')->firstOrFail();
        $bellaRecord = $bellaAppt->medicalRecord;

        $this->assertNotNull($bellaRecord);
        $this->assertSame($bellaRecord->vet_signed_at->toDateString(), $bellaAppt->appointment_date->toDateString());
    }
}
