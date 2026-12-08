<?php

namespace Tests\Feature;

use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PetPassportCrudTest extends TestCase
{
    use RefreshDatabase;

    private function tinyPngUpload(string $name = 'pet.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    public function test_owner_can_create_update_upload_replace_and_remove_pet_photo(): void
    {
        Storage::fake('public');

        $owner = User::create([
            'name' => 'Farhana',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $this->actingAs($owner);

        $createResp = $this->post('/owner/pets', [
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => '3.80',
            'allergies' => 'Penicillin',
            'neutered' => '1',
            'microchip_no' => '',
            'photo' => $this->tinyPngUpload('milo1.png'),
        ]);

        $pet = Pet::where('name', 'Milo')->firstOrFail();
        $createResp->assertRedirect(route('owner.pets.show', $pet));
        $this->assertNull($pet->microchip_no);
        $this->assertNotNull($pet->photo_path);
        Storage::disk('public')->assertExists($pet->photo_path);

        $oldPhoto = $pet->photo_path;

        // Replace photo deletes previous disk file
        $this->put('/owner/pets/'.$pet->id, [
            'name' => 'Milo Updated',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'age_months' => 25,
            'gender' => 'Male',
            'weight_kg' => '3.95',
            'microchip_no' => 'BD-9001',
            'photo' => $this->tinyPngUpload('milo2.png'),
        ])->assertRedirect(route('owner.pets.show', $pet));

        $pet->refresh();
        $this->assertSame('Milo Updated', $pet->name);
        $this->assertSame('BD-9001', $pet->microchip_no);
        $this->assertNotSame($oldPhoto, $pet->photo_path);
        Storage::disk('public')->assertMissing($oldPhoto);
        Storage::disk('public')->assertExists($pet->photo_path);

        $secondPhoto = $pet->photo_path;

        // Remove photo clears disk file and reverts to monogram fallback
        $this->put('/owner/pets/'.$pet->id, [
            'name' => 'Milo Updated',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'age_months' => 25,
            'gender' => 'Male',
            'weight_kg' => '3.95',
            'remove_photo' => '1',
        ])->assertRedirect(route('owner.pets.show', $pet));

        $pet->refresh();
        $this->assertNull($pet->photo_path);
        Storage::disk('public')->assertMissing($secondPhoto);
    }

    public function test_oversized_pet_photo_over_2mb_is_rejected(): void
    {
        Storage::fake('public');
        $owner = User::create(['name' => 'Farhana', 'email' => 'big@example.com', 'role' => 'owner', 'password' => 'password']);
        $this->actingAs($owner);

        $oversized = UploadedFile::fake()->create('huge.png', 2500, 'image/png');

        $this->post('/owner/pets', [
            'name' => 'Oversized',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Male',
            'weight_kg' => '3.50',
            'photo' => $oversized,
        ])->assertSessionHasErrors('photo');
    }

    public function test_owner_cannot_view_or_mutate_another_owners_pet(): void
    {
        $ownerA = User::create(['name' => 'Owner A', 'email' => 'a@example.com', 'role' => 'owner', 'password' => 'password']);
        $ownerB = User::create(['name' => 'Owner B', 'email' => 'b@example.com', 'role' => 'owner', 'password' => 'password']);

        $petA = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Luna',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Female',
            'weight_kg' => 2.80,
        ]);

        $this->actingAs($ownerB);
        $this->get('/owner/pets/'.$petA->id)->assertForbidden();
        $this->put('/owner/pets/'.$petA->id, [
            'name' => 'Hacked',
            'species' => 'Cat',
            'breed' => 'Deshi',
            'age_months' => 12,
            'gender' => 'Female',
            'weight_kg' => 2.80,
        ])->assertForbidden();
        $this->delete('/owner/pets/'.$petA->id)->assertForbidden();
    }

    public function test_zero_history_pet_hard_deletes_while_archive_flag_soft_deletes_and_restores(): void
    {
        Storage::fake('public');
        $owner = User::create(['name' => 'Farhana', 'email' => 'f@example.com', 'role' => 'owner', 'password' => 'password']);
        $this->actingAs($owner);

        // Hard delete when zero clinical history
        $tempPhoto = $this->tinyPngUpload('temp.png')->store('pets', 'public');
        $tempPet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Temp',
            'species' => 'Dog',
            'breed' => 'Spitz',
            'age_months' => 10,
            'gender' => 'Male',
            'weight_kg' => 6.00,
            'photo_path' => $tempPhoto,
        ]);

        $this->delete('/owner/pets/'.$tempPet->id)->assertRedirect(route('owner.pets.index'));
        $this->assertDatabaseMissing('pets', ['id' => $tempPet->id]);
        Storage::disk('public')->assertMissing($tempPhoto);

        // Archive & restore flow
        $rio = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Rio',
            'species' => 'Bird',
            'breed' => 'Cockatiel',
            'age_months' => 8,
            'gender' => 'Male',
            'weight_kg' => 0.10,
        ]);

        $this->delete('/owner/pets/'.$rio->id, ['archive' => '1'])
            ->assertRedirect(route('owner.pets.index'));
        $this->assertSoftDeleted('pets', ['id' => $rio->id]);

        $this->get('/owner/pets')->assertSee('Archived Pets (1)')->assertSee('Rio');

        $this->post('/owner/pets/'.$rio->id.'/restore')
            ->assertRedirect(route('owner.pets.index'));
        $this->assertDatabaseHas('pets', ['id' => $rio->id, 'deleted_at' => null]);
    }
}
