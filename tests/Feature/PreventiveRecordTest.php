<?php

namespace Tests\Feature;

use App\Models\Pet;
use App\Models\PreventiveRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PreventiveRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pet_parent_can_create_update_and_delete_self_logged_preventive_records_and_hard_delete_cascades(): void
    {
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
            'age_months' => 26,
            'gender' => 'Male',
            'weight_kg' => 3.70,
        ]);

        $this->actingAs($owner);

        // Validation: reject invalid care_type
        $this->post('/owner/pets/'.$pet->id.'/preventive-records', [
            'care_type' => 'Vitamin',
            'item_name' => 'Multivitamin Drops',
            'administered_date' => '2026-10-10',
            'next_due_date' => '2027-01-10',
        ])->assertSessionHasErrors('care_type');

        // Validation: reject next_due_date earlier than administered_date
        $this->post('/owner/pets/'.$pet->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Nobivac Tricat Trio',
            'administered_date' => '2026-10-10',
            'next_due_date' => '2026-10-01',
        ])->assertSessionHasErrors('next_due_date');

        // Create self-logged record
        $this->post('/owner/pets/'.$pet->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Nobivac Tricat Trio',
            'administered_date' => '2026-06-01',
            'next_due_date' => '2027-06-01',
            'batch_no' => 'LOT-44A',
            'notes' => 'Annual feline booster',
        ])->assertRedirect(route('owner.pets.show', $pet));

        $record = PreventiveRecord::where('pet_id', $pet->id)->firstOrFail();
        $this->assertNull($record->vet_id);
        $this->assertSame('Nobivac Tricat Trio', $record->item_name);
        $this->assertSame('Vaccine', $record->care_type);
        $this->assertSame('LOT-44A', $record->batch_no);

        $this->get('/owner/pets/'.$pet->id)
            ->assertOk()
            ->assertSee('Nobivac Tricat Trio')
            ->assertSee('LOT-44A')
            ->assertSee('Self-logged')
            ->assertSee('/owner/preventive-records/'.$record->id);

        // Update self-logged record
        $this->put('/owner/preventive-records/'.$record->id, [
            'care_type' => 'Flea/Tick',
            'item_name' => 'Frontline Plus Spot-On',
            'administered_date' => '2026-11-15',
            'next_due_date' => '2027-02-15',
            'batch_no' => '',
            'notes' => 'Topical dose',
        ])->assertRedirect(route('owner.pets.show', $pet));

        $record->refresh();
        $this->assertNull($record->vet_id);
        $this->assertSame('Flea/Tick', $record->care_type);
        $this->assertSame('Frontline Plus Spot-On', $record->item_name);
        $this->assertNull($record->batch_no);
        $this->assertSame('Topical dose', $record->notes);

        // Delete self-logged record
        $this->delete('/owner/preventive-records/'.$record->id)
            ->assertRedirect(route('owner.pets.show', $pet));

        $this->assertDatabaseMissing('preventive_records', ['id' => $record->id]);

        // Hard-delete zero-history pet cascades PreventiveRecord rows
        $cascadeRecord = PreventiveRecord::create([
            'pet_id' => $pet->id,
            'vet_id' => null,
            'item_name' => 'Drontal Cat',
            'care_type' => 'Deworming',
            'administered_date' => '2026-11-01',
            'next_due_date' => '2027-02-01',
        ]);

        $this->delete('/owner/pets/'.$pet->id)->assertRedirect(route('owner.pets.index'));
        $this->assertDatabaseMissing('pets', ['id' => $pet->id]);
        $this->assertDatabaseMissing('preventive_records', ['id' => $cascadeRecord->id]);
    }

    public function test_cross_owner_archived_pet_and_vet_logged_preventive_records_enforce_strict_guards(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $ownerA = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'district' => 'Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $ownerB = User::create([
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
        $vetBare = User::create([
            'name' => 'Farzana Karim',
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

        $petA = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Bella',
            'species' => 'Cat',
            'breed' => 'Local Deshi',
            'age_months' => 14,
            'gender' => 'Female',
            'weight_kg' => 2.90,
        ]);

        $selfRecord = PreventiveRecord::create([
            'pet_id' => $petA->id,
            'vet_id' => null,
            'item_name' => 'Drontal Cat',
            'care_type' => 'Deworming',
            'administered_date' => '2026-11-01',
            'next_due_date' => '2027-02-01',
        ]);

        // Guest & non-Pet-Parent role isolation
        $this->post('/owner/pets/'.$petA->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Rabies',
            'administered_date' => '2026-12-01',
            'next_due_date' => '2027-12-01',
        ])->assertRedirect('/login');

        $this->actingAs($vetUser)->post('/owner/pets/'.$petA->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Rabies',
            'administered_date' => '2026-12-01',
            'next_due_date' => '2027-12-01',
        ])->assertForbidden();

        $this->actingAs($admin)->post('/owner/pets/'.$petA->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Rabies',
            'administered_date' => '2026-12-01',
            'next_due_date' => '2027-12-01',
        ])->assertForbidden();

        // Cross-owner isolation
        $this->actingAs($ownerB)->post('/owner/pets/'.$petA->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Rabies',
            'administered_date' => '2026-12-01',
            'next_due_date' => '2027-12-01',
        ])->assertForbidden();

        $this->actingAs($ownerB)->put('/owner/preventive-records/'.$selfRecord->id, [
            'care_type' => 'Deworming',
            'item_name' => 'Hacked',
            'administered_date' => '2026-11-01',
            'next_due_date' => '2027-02-01',
        ])->assertForbidden();

        $this->actingAs($ownerB)->delete('/owner/preventive-records/'.$selfRecord->id)
            ->assertForbidden();

        // Active-pet guard: archived pet blocks create/update/delete
        $petA->delete();

        $this->actingAs($ownerA)->post('/owner/pets/'.$petA->id.'/preventive-records', [
            'care_type' => 'Vaccine',
            'item_name' => 'Rabies',
            'administered_date' => '2026-12-01',
            'next_due_date' => '2027-12-01',
        ])->assertNotFound();

        $this->actingAs($ownerA)->put('/owner/preventive-records/'.$selfRecord->id, [
            'care_type' => 'Deworming',
            'item_name' => 'Updated Archived',
            'administered_date' => '2026-11-01',
            'next_due_date' => '2027-02-01',
        ])->assertForbidden();

        $this->actingAs($ownerA)->delete('/owner/preventive-records/'.$selfRecord->id)
            ->assertForbidden();

        $petA->restore();

        // Veterinarian-logged records remain strictly read-only with "Logged by Dr. X" badge
        $vetRecord = PreventiveRecord::create([
            'pet_id' => $petA->id,
            'vet_id' => $vetUser->id,
            'item_name' => 'Nobivac Rabies',
            'care_type' => 'Vaccine',
            'administered_date' => '2026-06-10',
            'next_due_date' => '2027-06-10',
            'batch_no' => 'VET-99',
        ]);
        PreventiveRecord::create([
            'pet_id' => $petA->id,
            'vet_id' => $vetBare->id,
            'item_name' => 'Nobivac Tricat',
            'care_type' => 'Vaccine',
            'administered_date' => '2026-07-10',
            'next_due_date' => '2027-07-10',
        ]);

        $page = $this->actingAs($ownerA)->get('/owner/pets/'.$petA->id);
        $page->assertOk()
            ->assertSee('Logged by Dr. Mahmudul Hasan')
            ->assertDontSee('Logged by Dr. Dr.')
            ->assertSee('Logged by Dr. Farzana Karim')
            ->assertDontSee('/owner/preventive-records/'.$vetRecord->id);

        $this->actingAs($ownerA)->put('/owner/preventive-records/'.$vetRecord->id, [
            'care_type' => 'Vaccine',
            'item_name' => 'Tampered Name',
            'administered_date' => '2026-06-10',
            'next_due_date' => '2027-06-10',
        ])->assertForbidden();

        $this->actingAs($ownerA)->delete('/owner/preventive-records/'.$vetRecord->id)
            ->assertForbidden();

        $vetRecord->refresh();
        $this->assertSame('Nobivac Rabies', $vetRecord->item_name);
        $this->assertDatabaseHas('preventive_records', ['id' => $vetRecord->id]);
    }

    public function test_pet_passport_surfaces_overdue_and_due_soon_preventive_countdown_alerts_live_via_wall_clock(): void
    {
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
            'name' => 'Bella',
            'species' => 'Cat',
            'breed' => 'Local Deshi',
            'age_months' => 14,
            'gender' => 'Female',
            'weight_kg' => 2.90,
        ]);

        // 1. Overdue (< TODAY)
        PreventiveRecord::create([
            'pet_id' => $pet->id,
            'vet_id' => null,
            'item_name' => 'Drontal Cat Dewormer',
            'care_type' => 'Deworming',
            'administered_date' => '2026-09-04',
            'next_due_date' => '2026-12-04',
        ]);

        // 2. Due today (== TODAY)
        PreventiveRecord::create([
            'pet_id' => $pet->id,
            'vet_id' => null,
            'item_name' => 'Revolution Spot-On',
            'care_type' => 'Flea/Tick',
            'administered_date' => '2026-11-16',
            'next_due_date' => '2026-12-16',
        ]);

        // 3. Exact +14 days boundary (== TODAY + 14d)
        PreventiveRecord::create([
            'pet_id' => $pet->id,
            'vet_id' => null,
            'item_name' => 'Nobivac Tricat Booster',
            'care_type' => 'Vaccine',
            'administered_date' => '2025-12-30',
            'next_due_date' => '2026-12-30',
        ]);

        // 4. Outside 14-day window (== TODAY + 15d)
        PreventiveRecord::create([
            'pet_id' => $pet->id,
            'vet_id' => null,
            'item_name' => 'Future Rabies Shot',
            'care_type' => 'Vaccine',
            'administered_date' => '2025-12-31',
            'next_due_date' => '2026-12-31',
        ]);

        $this->actingAs($owner)
            ->get('/owner/pets/'.$pet->id)
            ->assertOk()
            ->assertSee('Due / Overdue Preventive Alerts')
            ->assertSee('1 overdue')
            ->assertSee('2 due within 14 days')
            ->assertSee('Overdue by 12 days')
            ->assertSee('Due today')
            ->assertSee('Due in 14 days')
            ->assertSee('Up to date');

        // Advance clock by 1 day: Revolution shifts to Overdue by 1 day, Future Rabies enters 14d window
        Carbon::setTestNow('2026-12-17 10:00:00');

        $this->actingAs($owner)
            ->get('/owner/pets/'.$pet->id)
            ->assertOk()
            ->assertSee('2 overdue')
            ->assertSee('2 due within 14 days')
            ->assertSee('Overdue by 1 day')
            ->assertSee('Due in 14 days');
    }
}
