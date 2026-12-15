<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\PromoCode;
use App\Models\PromoCodeRedemption;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PromoCodeAndRedemptionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_create_toggle_and_delete_unused_promo_codes_while_redeemed_codes_block_hard_deletion_and_non_admins_are_forbidden(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'district' => 'Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $owner = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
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
            'clinic_name' => 'Dhanmondi Pet Care',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'clinic_address' => 'Road 9/A, Dhanmondi',
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        // Guests & non-admins blocked on admin promo workspace
        $this->get('/admin/promos')->assertRedirect('/login');
        $this->post('/admin/promos', [])->assertRedirect('/login');

        foreach ([$owner, $vetUser] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get('/admin/promos')->assertForbidden();
            $this->actingAs($nonAdmin)->post('/admin/promos', [])->assertForbidden();
        }

        // Admin creates flat, percentage-capped, and temporary unused coupons
        $this->actingAs($admin)
            ->post('/admin/promos', [
                'code' => ' paws50 ',
                'discount_type' => 'flat',
                'discount_value' => 50,
                'max_uses' => 50,
                'expires_at' => '2026-12-31',
            ])
            ->assertRedirect('/admin/promos');

        $this->actingAs($admin)
            ->post('/admin/promos', [
                'code' => 'CAP30',
                'discount_type' => 'percent',
                'discount_value' => 50,
                'max_discount_bdt' => 30,
            ])
            ->assertRedirect('/admin/promos');

        $this->actingAs($admin)
            ->post('/admin/promos', [
                'code' => 'TEMP10',
                'discount_type' => 'flat',
                'discount_value' => 10,
            ])
            ->assertRedirect('/admin/promos');

        // Duplicate normalized code rejected
        $this->actingAs($admin)
            ->post('/admin/promos', [
                'code' => 'PAWS50',
                'discount_type' => 'flat',
                'discount_value' => 25,
            ])
            ->assertSessionHasErrors('code');

        $paws50 = PromoCode::where('code', 'PAWS50')->firstOrFail();
        $cap30 = PromoCode::where('code', 'CAP30')->firstOrFail();
        $temp10 = PromoCode::where('code', 'TEMP10')->firstOrFail();

        // Non-admins cannot toggle or delete an existing Promo Code
        foreach ([$owner, $vetUser] as $nonAdmin) {
            $this->actingAs($nonAdmin)->post('/admin/promos/'.$paws50->id.'/toggle')->assertForbidden();
            $this->actingAs($nonAdmin)->delete('/admin/promos/'.$paws50->id)->assertForbidden();
        }

        $this->assertTrue((bool) $paws50->is_active);
        $this->assertSame(50, $cap30->discount_value);
        $this->assertSame(30, $cap30->max_discount_bdt);

        $this->actingAs($admin)
            ->get('/admin/promos')
            ->assertOk()
            ->assertSee('PAWS50')
            ->assertSee('CAP30')
            ->assertSee('TEMP10')
            ->assertSee('0 / 50');

        // Toggle active -> inactive -> active
        $this->actingAs($admin)->post('/admin/promos/'.$paws50->id.'/toggle')->assertRedirect('/admin/promos');
        $this->assertFalse((bool) $paws50->fresh()->is_active);

        $this->actingAs($admin)->post('/admin/promos/'.$paws50->id.'/toggle')->assertRedirect('/admin/promos');
        $this->assertTrue((bool) $paws50->fresh()->is_active);

        // Unused promo deletes cleanly
        $this->actingAs($admin)->delete('/admin/promos/'.$temp10->id)->assertRedirect('/admin/promos');
        $this->assertDatabaseMissing('promo_codes', ['code' => 'TEMP10']);

        // Record a real redemption for PAWS50 -> hard-delete must now be blocked
        $pet = Pet::create([
            'owner_id' => $owner->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
        ]);
        $appointment = Appointment::create([
            'booking_code' => 'PS-PRMO1',
            'pet_id' => $pet->id,
            'owner_id' => $owner->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Routine wellness visit',
            'status' => 'confirmed',
        ]);
        PromoCodeRedemption::create([
            'promo_code_id' => $paws50->id,
            'user_id' => $owner->id,
            'appointment_id' => $appointment->id,
            'discount_amount' => 50,
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/promos')
            ->assertOk()
            ->assertSee('1 / 50');

        $this->actingAs($admin)
            ->delete('/admin/promos/'.$paws50->id)
            ->assertRedirect('/admin/promos')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('promo_codes', ['id' => $paws50->id, 'code' => 'PAWS50']);
        $this->assertDatabaseHas('promo_code_redemptions', ['promo_code_id' => $paws50->id]);
    }

    public function test_live_ajax_promo_validation_computes_deposit_only_flat_and_percent_caps_and_returns_422_for_all_rejection_reasons(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $admin = User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'password' => 'password',
        ]);
        $ownerA = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $ownerB = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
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
            'available_windows' => ['Morning (10AM-1PM)'],
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);

        // Role isolation
        $this->actingAs($vetUser)->postJson('/owner/promo/validate', ['code' => 'PAWS50'])->assertForbidden();
        $this->actingAs($admin)->postJson('/owner/promo/validate', ['code' => 'PAWS50'])->assertForbidden();

        $paws50 = PromoCode::create([
            'code' => 'PAWS50',
            'discount_type' => 'flat',
            'discount_value' => 50,
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'BIG150',
            'discount_type' => 'flat',
            'discount_value' => 150,
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'HALF30',
            'discount_type' => 'percent',
            'discount_value' => 50,
            'max_discount_bdt' => 30,
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'FREE100',
            'discount_type' => 'percent',
            'discount_value' => 100,
            'max_discount_bdt' => 100,
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'OLD20',
            'discount_type' => 'percent',
            'discount_value' => 20,
            'expires_at' => '2026-12-15',
            'is_active' => true,
        ]);
        $soldOut = PromoCode::create([
            'code' => 'SOLDOUT',
            'discount_type' => 'flat',
            'discount_value' => 40,
            'max_uses' => 1,
            'is_active' => true,
        ]);

        // Valid lowercase input -> normalized uppercase & exact deposit-only discount math
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', [
                'code' => ' paws50 ',
                'consult_mode' => 'clinic',
                'vet_profile_id' => $vet->id,
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'code' => 'PAWS50',
                'discount_amount' => 50,
                'deposit_after_discount' => 50,
                'online_payable' => 50,
            ]);

        // Tele-Vet includes prepaid online_fee (450), untouched by Promo Code
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', [
                'code' => 'PAWS50',
                'consult_mode' => 'online',
                'vet_profile_id' => $vet->id,
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'code' => 'PAWS50',
                'discount_amount' => 50,
                'deposit_after_discount' => 50,
                'online_payable' => 500,
            ]);

        // Flat discount exceeding deposit caps at 100 (0 deposit remaining)
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', [
                'code' => 'BIG150',
                'consult_mode' => 'online',
                'vet_profile_id' => $vet->id,
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'code' => 'BIG150',
                'discount_amount' => 100,
                'deposit_after_discount' => 0,
                'online_payable' => 450,
            ]);

        // Percent with max_discount_bdt cap (50% of 100 = 50 -> capped at 30)
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', [
                'code' => 'HALF30',
                'consult_mode' => 'clinic',
                'vet_profile_id' => $vet->id,
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'code' => 'HALF30',
                'discount_amount' => 30,
                'deposit_after_discount' => 70,
                'online_payable' => 70,
            ]);

        // 100% deposit waiver on In-Clinic -> 0 online payable
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', [
                'code' => 'FREE100',
                'consult_mode' => 'clinic',
                'vet_profile_id' => $vet->id,
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'code' => 'FREE100',
                'discount_amount' => 100,
                'deposit_after_discount' => 0,
                'online_payable' => 0,
            ]);

        // 1. Unknown/invalid code -> 422
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', ['code' => 'NOPE99'])
            ->assertStatus(422)
            ->assertJsonPath('valid', false);

        // 2. Inactive code -> 422
        $paws50->update(['is_active' => false]);
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', ['code' => 'PAWS50'])
            ->assertStatus(422)
            ->assertJsonPath('valid', false);
        $paws50->update(['is_active' => true]);

        // 3. Expired code -> 422
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', ['code' => 'OLD20'])
            ->assertStatus(422)
            ->assertJsonPath('valid', false);

        // Prepare pets/appointments for limit & already-used 422 checks
        $petB = Pet::create([
            'owner_id' => $ownerB->id,
            'name' => 'Rex',
            'species' => 'Dog',
            'breed' => 'Deshi',
            'age_months' => 18,
            'gender' => 'Male',
            'weight_kg' => 14.00,
        ]);
        $apptB = Appointment::create([
            'booking_code' => 'PS-SOLD1',
            'pet_id' => $petB->id,
            'owner_id' => $ownerB->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup',
            'status' => 'confirmed',
        ]);
        PromoCodeRedemption::create([
            'promo_code_id' => $soldOut->id,
            'user_id' => $ownerB->id,
            'appointment_id' => $apptB->id,
            'discount_amount' => 40,
            'created_at' => now(),
        ]);

        // 4. Global usage limit reached -> 422
        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', ['code' => 'SOLDOUT'])
            ->assertStatus(422)
            ->assertJsonPath('valid', false);

        // 5. Already used by this Pet Parent -> 422
        $petA = Pet::create([
            'owner_id' => $ownerA->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian',
            'age_months' => 24,
            'gender' => 'Male',
            'weight_kg' => 3.70,
        ]);
        $apptA = Appointment::create([
            'booking_code' => 'PS-USED1',
            'pet_id' => $petA->id,
            'owner_id' => $ownerA->id,
            'vet_id' => $vetUser->id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => '2026-12-17',
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Checkup',
            'status' => 'confirmed',
        ]);
        PromoCodeRedemption::create([
            'promo_code_id' => $paws50->id,
            'user_id' => $ownerA->id,
            'appointment_id' => $apptA->id,
            'discount_amount' => 50,
            'created_at' => now(),
        ]);

        $this->actingAs($ownerA)
            ->postJson('/owner/promo/validate', ['code' => 'PAWS50'])
            ->assertStatus(422)
            ->assertJsonPath('valid', false);
    }

    public function test_booking_checkout_atomically_redeems_promo_codes_records_promo_waived_invoices_and_enforces_per_user_and_global_limits(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $vetUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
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
            'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
            'available_windows' => ['Morning (10AM-1PM)', 'Evening (5PM-9PM)'],
            'slots_per_window' => 5,
            'listing_plan_type' => 'paid',
            'listing_expires_at' => now()->addDays(20),
        ]);
        $vet->syncAcceptedSpecies(['Cat', 'Dog']);

        $ownerA = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@example.com',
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

        $ownerB = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir@example.com',
            'role' => 'owner',
            'password' => 'password',
        ]);
        $rex = Pet::create([
            'owner_id' => $ownerB->id,
            'name' => 'Rex',
            'species' => 'Dog',
            'breed' => 'German Shepherd',
            'age_months' => 30,
            'gender' => 'Male',
            'weight_kg' => 28.50,
        ]);

        $free100 = PromoCode::create([
            'code' => 'FREE100',
            'discount_type' => 'percent',
            'discount_value' => 100,
            'max_discount_bdt' => 100,
            'max_uses' => 2,
            'is_active' => true,
        ]);
        $limited50 = PromoCode::create([
            'code' => 'LIMITED50',
            'discount_type' => 'flat',
            'discount_value' => 50,
            'max_uses' => 1,
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'EXPIRED10',
            'discount_type' => 'flat',
            'discount_value' => 10,
            'expires_at' => '2026-12-15',
            'is_active' => true,
        ]);

        // Booking form renders Promo Code input & live validation endpoint
        $this->actingAs($ownerA)
            ->get('/owner/book/'.$vet->id)
            ->assertOk()
            ->assertSee('name="promo_code"', false)
            ->assertSee(route('owner.promo.validate'));

        // 1. In-Clinic 100% Promo Waiver -> online_paid_amount = 0, payment_method = 'Promo Waived', due_at_visit = 600
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $milo->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'Annual booster check',
                'promo_code' => ' free100 ',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        $invoice1 = Invoice::firstOrFail();
        $appt1 = $invoice1->appointment;

        $this->assertSame($free100->id, $invoice1->promo_code_id);
        $this->assertSame('FREE100', $invoice1->promo_code_snapshot);
        $this->assertSame(100, $invoice1->promo_discount);
        $this->assertSame(600, $invoice1->vet_fee);
        $this->assertSame(0, $invoice1->online_paid_amount);
        $this->assertSame(600, $invoice1->due_at_visit_amount);
        $this->assertSame('Promo Waived', $invoice1->payment_method);

        $this->assertDatabaseHas('promo_code_redemptions', [
            'promo_code_id' => $free100->id,
            'user_id' => $ownerA->id,
            'appointment_id' => $appt1->id,
            'discount_amount' => 100,
        ]);

        $this->actingAs($ownerA)
            ->get('/invoices/'.$invoice1->id)
            ->assertOk()
            ->assertSee('FREE100')
            ->assertSee('Promo Waived')
            ->assertSee('৳0 — Promo Waived')
            ->assertSee('৳600');

        // 2. Same Pet Parent cannot redeem FREE100 a second time
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $milo->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Second booking attempt',
                'promo_code' => 'FREE100',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertSessionHasErrors('promo_code');

        $this->assertDatabaseCount('appointments', 1);

        // 3. Pet Parent B redeems LIMITED50 on Online Tele-Vet -> 50 deposit + 450 online fee = 500 online, 0 due at visit
        $this->actingAs($ownerB)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $rex->id,
                'consult_mode' => 'online',
                'visit_reason' => 'Sudden Illness',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Morning (10AM-1PM)',
                'symptoms' => 'Skin itching',
                'promo_code' => 'LIMITED50',
                'payment_method' => 'Nagad',
                'policy_ack' => '1',
            ])
            ->assertRedirect();

        $invoice2 = Invoice::orderByDesc('id')->firstOrFail();
        $this->assertSame($limited50->id, $invoice2->promo_code_id);
        $this->assertSame('LIMITED50', $invoice2->promo_code_snapshot);
        $this->assertSame(50, $invoice2->promo_discount);
        $this->assertSame(450, $invoice2->vet_fee);
        $this->assertSame(500, $invoice2->online_paid_amount);
        $this->assertSame(0, $invoice2->due_at_visit_amount);
        $this->assertSame('Nagad', $invoice2->payment_method);

        // 4. Global max_uses exhausted (LIMITED50 was max_uses=1) blocks Pet Parent A
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $milo->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Attempt with exhausted code',
                'promo_code' => 'LIMITED50',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertSessionHasErrors('promo_code');

        // 5. Expired promo rejected on checkout submit without consuming a slot
        $this->actingAs($ownerA)
            ->post('/owner/book/'.$vet->id, [
                'pet_id' => $milo->id,
                'consult_mode' => 'clinic',
                'visit_reason' => 'Wellness Exam',
                'appointment_date' => '2026-12-17',
                'time_window' => 'Evening (5PM-9PM)',
                'symptoms' => 'Attempt with expired code',
                'promo_code' => 'EXPIRED10',
                'payment_method' => 'bKash',
                'policy_ack' => '1',
            ])
            ->assertSessionHasErrors('promo_code');

        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_database_seeder_seeds_promo_codes_and_redeemed_appointment_cleanly(): void
    {
        $this->seed();

        $this->assertDatabaseHas('promo_codes', ['code' => 'PAWS50', 'is_active' => true]);
        $this->assertDatabaseHas('promo_codes', ['code' => 'FREE100', 'is_active' => true]);
        $this->assertDatabaseHas('promo_codes', ['code' => 'OLD20']);
        $this->assertDatabaseHas('invoices', [
            'promo_code_snapshot' => 'PAWS50',
            'promo_discount' => 50,
            'online_paid_amount' => 500,
        ]);
    }
}
