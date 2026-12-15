<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PreventiveRecord;
use App\Models\PromoCode;
use App\Models\PromoCodeRedemption;
use App\Models\User;
use App\Models\VetListingPayment;
use App\Models\VetProfile;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Admin
        User::create([
            'name' => 'Petshashto Admin',
            'email' => 'admin@petshashto.bd',
            'phone' => '+880 1700-000001',
            'district' => 'Dhaka',
            'thana_area' => 'Banani',
            'address' => 'Road 11, Banani, Dhaka',
            'role' => 'admin',
            'password' => 'password',
        ]);

        // 2. Pet Parents
        $farhana = User::create([
            'name' => 'Farhana Rahman',
            'email' => 'farhana@petshashto.bd',
            'phone' => '+880 1711-223344',
            'district' => 'Dhaka',
            'thana_area' => 'Dhanmondi',
            'address' => 'House 18, Road 9/A, Dhanmondi, Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        $tanvir = User::create([
            'name' => 'Tanvir Ahmed',
            'email' => 'tanvir@petshashto.bd',
            'phone' => '+880 1812-556677',
            'district' => 'Dhaka',
            'thana_area' => 'Uttara',
            'address' => 'Sector 7, Road 12, Uttara, Dhaka',
            'role' => 'owner',
            'password' => 'password',
        ]);

        // 3. Pets (including 1 soft-deleted archived pet example; zero binary files required on disk)
        $milo = Pet::create([
            'owner_id' => $farhana->id,
            'name' => 'Milo',
            'species' => 'Cat',
            'breed' => 'Persian Longhair',
            'dob' => now()->subMonths(26)->toDateString(),
            'age_months' => 26,
            'gender' => 'Male',
            'weight_kg' => 3.70,
            'allergies' => 'Penicillin',
            'neutered' => true,
            'microchip_no' => null,
        ]);

        $bella = Pet::create([
            'owner_id' => $farhana->id,
            'name' => 'Bella',
            'species' => 'Cat',
            'breed' => 'Local Deshi',
            'dob' => now()->subMonths(14)->toDateString(),
            'age_months' => 14,
            'gender' => 'Female',
            'weight_kg' => 2.90,
            'allergies' => null,
            'neutered' => true,
            'microchip_no' => null,
        ]);

        $rio = Pet::create([
            'owner_id' => $farhana->id,
            'name' => 'Rio',
            'species' => 'Bird',
            'breed' => 'Cockatiel',
            'dob' => now()->subMonths(8)->toDateString(),
            'age_months' => 8,
            'gender' => 'Male',
            'weight_kg' => 0.10,
            'allergies' => null,
            'neutered' => false,
            'microchip_no' => null,
        ]);
        $rio->delete();

        $rex = Pet::create([
            'owner_id' => $tanvir->id,
            'name' => 'Rex',
            'species' => 'Dog',
            'breed' => 'German Shepherd',
            'dob' => now()->subMonths(30)->toDateString(),
            'age_months' => 30,
            'gender' => 'Male',
            'weight_kg' => 28.50,
            'allergies' => 'Sulfonamides',
            'neutered' => false,
            'microchip_no' => '985112004819201',
        ]);

        $coco = Pet::create([
            'owner_id' => $tanvir->id,
            'name' => 'Coco',
            'species' => 'Rabbit/Exotic',
            'breed' => 'Dutch Rabbit',
            'dob' => now()->subMonths(10)->toDateString(),
            'age_months' => 10,
            'gender' => 'Female',
            'weight_kg' => 1.60,
            'allergies' => null,
            'neutered' => false,
            'microchip_no' => null,
        ]);

        // 4. Five Veterinarians across 4 districts (Active Paid, Trial, Expired, Suspended)
        $vetsData = [
            [
                'name' => 'Dr. Mahmudul Hasan',
                'email' => 'mahmud@petshashto.bd',
                'phone' => '+880 1715-889900',
                'district' => 'Dhaka',
                'thana_area' => 'Dhanmondi',
                'degree' => 'DVM (BAU), MS in Medicine',
                'specialty' => 'Feline & Small Animal Medicine',
                'clinic_name' => 'Dhanmondi Pet Care & Wellness Center',
                'clinic_address' => 'Satmasjid Road, House 44, Dhanmondi, Dhaka',
                'offers_clinic' => true,
                'clinic_fee' => 600,
                'offers_online' => true,
                'online_fee' => 450,
                'offers_home_visit' => true,
                'home_visit_fee' => 1400,
                'slots_per_window' => 3,
                'is_suspended' => false,
                'listing_plan_type' => 'paid',
                'listing_expires_at' => now()->addDays(24),
                'bio' => '9+ years treating Persian/Deshi cats and indoor dogs across Dhanmondi and Dhaka.',
                'species' => ['Cat', 'Dog'],
                'services' => ['Wellness Exam', 'Vaccination', 'Deworming', 'Dermatology'],
            ],
            [
                'name' => 'Dr. Farzana Karim',
                'email' => 'farzana@petshashto.bd',
                'phone' => '+880 1911-334455',
                'district' => 'Dhaka',
                'thana_area' => 'Gulshan',
                'degree' => 'DVM, MS in Surgery',
                'specialty' => 'Surgery, Avian & Exotic Care',
                'clinic_name' => 'Gulshan Companion & Exotic Vet',
                'clinic_address' => 'Road 71, Gulshan-2, Dhaka',
                'offers_clinic' => true,
                'clinic_fee' => 700,
                'offers_online' => true,
                'online_fee' => 500,
                'offers_home_visit' => false,
                'home_visit_fee' => 1500,
                'slots_per_window' => 3,
                'is_suspended' => false,
                'listing_plan_type' => 'paid',
                'listing_expires_at' => now()->addDays(18),
                'bio' => 'Soft-tissue surgery, rabbit/bird wellness, and post-operative recovery protocols.',
                'species' => ['Cat', 'Dog', 'Bird', 'Rabbit/Exotic'],
                'services' => ['Wellness Exam', 'Spay / Neuter', 'Soft-Tissue Surgery', 'Avian / Exotic Care'],
            ],
            [
                'name' => 'Dr. Rafiqul Islam',
                'email' => 'rafiq@petshashto.bd',
                'phone' => '+880 1755-667788',
                'district' => 'Sylhet',
                'thana_area' => 'Zindabazar',
                'degree' => 'DVM (SAU)',
                'specialty' => 'Small Animal Medicine & Dermatology',
                'clinic_name' => 'Sylhet Paws & Pet Health Point',
                'clinic_address' => 'East Zindabazar Main Road, Sylhet',
                'offers_clinic' => true,
                'clinic_fee' => 450,
                'offers_online' => true,
                'online_fee' => 300,
                'offers_home_visit' => true,
                'home_visit_fee' => 1000,
                'slots_per_window' => 4,
                'is_suspended' => false,
                'listing_plan_type' => 'trial',
                'listing_expires_at' => now()->addDays(22),
                'bio' => 'Serving Sylhet pet families with preventive immunizations and Tele-Vet care.',
                'species' => ['Cat', 'Dog'],
                'services' => ['Wellness Exam', 'Vaccination', 'Deworming', 'Grooming & Hygiene'],
            ],
            [
                'name' => 'Dr. Nusrat Jahan',
                'email' => 'nusrat@petshashto.bd',
                'phone' => '+880 1833-778899',
                'district' => 'Chattogram',
                'thana_area' => 'Khulshi',
                'degree' => 'DVM (CVASU)',
                'specialty' => 'Companion Animal Diagnostics',
                'clinic_name' => 'Khulshi Vet Diagnostic Clinic',
                'clinic_address' => 'South Khulshi Road 2, Chattogram',
                'offers_clinic' => true,
                'clinic_fee' => 550,
                'offers_online' => true,
                'online_fee' => 400,
                'offers_home_visit' => false,
                'home_visit_fee' => 1200,
                'slots_per_window' => 3,
                'is_suspended' => false,
                'listing_plan_type' => 'paid',
                'listing_expires_at' => now()->subDays(5), // Expired: hidden from directory
                'bio' => 'CVASU graduate providing diagnostic workups and rabbit care in Chattogram.',
                'species' => ['Cat', 'Dog', 'Rabbit/Exotic'],
                'services' => ['Wellness Exam', 'Diagnostics / Lab'],
            ],
            [
                'name' => 'Dr. Kamrul Islam',
                'email' => 'kamrul@petshashto.bd',
                'phone' => '+880 1611-220099',
                'district' => 'Dhaka',
                'thana_area' => 'Motijheel',
                'degree' => 'DVM',
                'specialty' => 'General Practice',
                'clinic_name' => 'Motijheel Companion Clinic',
                'clinic_address' => 'Dilkusha C/A, Motijheel, Dhaka',
                'offers_clinic' => true,
                'clinic_fee' => 500,
                'offers_online' => false,
                'online_fee' => 400,
                'offers_home_visit' => false,
                'home_visit_fee' => 1200,
                'slots_per_window' => 3,
                'is_suspended' => true, // Suspended by Admin: hidden from directory
                'listing_plan_type' => 'trial',
                'listing_expires_at' => now()->addDays(20),
                'bio' => 'Currently paused by Admin moderation.',
                'species' => ['Cat', 'Dog'],
                'services' => ['Wellness Exam'],
            ],
        ];

        $seededVets = [];

        foreach ($vetsData as $data) {
            $vetUser = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'district' => $data['district'],
                'thana_area' => $data['thana_area'],
                'address' => $data['clinic_address'],
                'role' => 'vet',
                'password' => 'password',
            ]);

            $profile = VetProfile::create([
                'user_id' => $vetUser->id,
                'degree' => $data['degree'],
                'specialty' => $data['specialty'],
                'clinic_name' => $data['clinic_name'],
                'district' => $data['district'],
                'thana_area' => $data['thana_area'],
                'clinic_address' => $data['clinic_address'],
                'offers_clinic' => $data['offers_clinic'],
                'clinic_fee' => $data['clinic_fee'],
                'offers_online' => $data['offers_online'],
                'online_fee' => $data['online_fee'],
                'offers_home_visit' => $data['offers_home_visit'],
                'home_visit_fee' => $data['home_visit_fee'],
                'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
                'available_windows' => PetshashtoTaxonomy::DEFAULT_TIME_WINDOWS,
                'slots_per_window' => $data['slots_per_window'],
                'is_suspended' => $data['is_suspended'],
                'listing_plan_type' => $data['listing_plan_type'],
                'listing_expires_at' => $data['listing_expires_at'],
                'bio' => $data['bio'],
            ]);

            $profile->syncAcceptedSpecies($data['species']);
            $profile->syncClinicServices($data['services']);
            $seededVets[$data['email']] = $profile;
        }

        // 5. Saved Veterinarians (Farhana Rahman's 2 favorite practitioners)
        foreach (['mahmud@petshashto.bd', 'farzana@petshashto.bd'] as $favEmail) {
            DB::table('favorite_vets')->insert([
                'user_id' => $farhana->id,
                'vet_profile_id' => $seededVets[$favEmail]->id,
                'created_at' => now(),
            ]);
        }

        // 6. Veterinarian Listing Plan Renewal Ledger (1 paid renewal each for Dr. Mahmudul & Dr. Farzana)
        $mahmudProfile = $seededVets['mahmud@petshashto.bd'];
        VetListingPayment::create([
            'vet_profile_id' => $mahmudProfile->id,
            'entry_type' => 'renewal',
            'amount_bdt' => PetshashtoTaxonomy::LISTING_PLAN_MONTHLY_FEE_BDT,
            'days_added' => PetshashtoTaxonomy::LISTING_PLAN_CYCLE_DAYS,
            'payment_method' => 'bKash',
            'period_starts_at' => now()->subDays(6),
            'period_ends_at' => $mahmudProfile->listing_expires_at,
            'granted_by_admin_id' => null,
            'note' => '30-day Listing Plan renewal via simulated bKash checkout.',
            'created_at' => now()->subDays(6),
        ]);

        $farzanaProfile = $seededVets['farzana@petshashto.bd'];
        VetListingPayment::create([
            'vet_profile_id' => $farzanaProfile->id,
            'entry_type' => 'renewal',
            'amount_bdt' => PetshashtoTaxonomy::LISTING_PLAN_MONTHLY_FEE_BDT,
            'days_added' => PetshashtoTaxonomy::LISTING_PLAN_CYCLE_DAYS,
            'payment_method' => 'Nagad',
            'period_starts_at' => now()->subDays(12),
            'period_ends_at' => $farzanaProfile->listing_expires_at,
            'granted_by_admin_id' => null,
            'note' => '30-day Listing Plan renewal via simulated Nagad checkout.',
            'created_at' => now()->subDays(12),
        ]);

        // 7. Preventive Records (Milo +8d due-soon Vet-logged vaccine; Bella -12d overdue self-logged deworming)
        PreventiveRecord::create([
            'pet_id' => $milo->id,
            'vet_id' => $mahmudProfile->user_id,
            'item_name' => 'Nobivac Tricat Trio Booster',
            'care_type' => 'Vaccine',
            'administered_date' => now()->subDays(357)->toDateString(),
            'next_due_date' => now()->addDays(8)->toDateString(),
            'batch_no' => 'NV-8841',
            'notes' => 'Annual feline core booster administered at Dhanmondi Clinic.',
        ]);

        PreventiveRecord::create([
            'pet_id' => $bella->id,
            'vet_id' => null,
            'item_name' => 'Drontal Cat Tablet',
            'care_type' => 'Deworming',
            'administered_date' => now()->subDays(102)->toDateString(),
            'next_due_date' => now()->subDays(12)->toDateString(),
            'batch_no' => null,
            'notes' => 'Quarterly indoor deworming dose.',
        ]);

        // 8. Admin-Managed Promo Codes (PAWS50, FREE100, OLD20)
        $paws50 = PromoCode::create([
            'code' => 'PAWS50',
            'discount_type' => 'flat',
            'discount_value' => 50,
            'max_discount_bdt' => null,
            'max_uses' => 50,
            'expires_at' => now()->addDays(25)->toDateString(),
            'is_active' => true,
        ]);

        PromoCode::create([
            'code' => 'FREE100',
            'discount_type' => 'percent',
            'discount_value' => 100,
            'max_discount_bdt' => 100,
            'max_uses' => 20,
            'expires_at' => now()->addDays(20)->toDateString(),
            'is_active' => true,
        ]);

        PromoCode::create([
            'code' => 'OLD20',
            'discount_type' => 'percent',
            'discount_value' => 20,
            'max_discount_bdt' => 50,
            'max_uses' => 30,
            'expires_at' => now()->subDays(10)->toDateString(),
            'is_active' => true,
        ]);

        // 9. Baseline Confirmed Appointments, Split Invoices & Promo Redemption
        $nusratProfile = $seededVets['nusrat@petshashto.bd'];

        $miloCriticalAppt = Appointment::create([
            'booking_code' => 'PS-MILO01',
            'pet_id' => $milo->id,
            'owner_id' => $farhana->id,
            'vet_id' => $mahmudProfile->user_id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => now()->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Repeated vomiting and refusal to eat since morning.',
            'triage_level' => 'CRITICAL',
            'ai_triage_json' => null,
            'online_meeting_link' => null,
            'status' => 'confirmed',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-2026-0001',
            'appointment_id' => $miloCriticalAppt->id,
            'booking_deposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'promo_code_id' => null,
            'promo_code_snapshot' => null,
            'promo_discount' => 0,
            'vet_fee' => $mahmudProfile->clinic_fee,
            'online_paid_amount' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'due_at_visit_amount' => $mahmudProfile->clinic_fee,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        $cocoTeleDate = now()->addDays(2);
        if ($cocoTeleDate->format('D') === 'Fri') {
            $cocoTeleDate = $cocoTeleDate->addDay();
        }

        $cocoTeleAppt = Appointment::create([
            'booking_code' => 'PS-COCO02',
            'pet_id' => $coco->id,
            'owner_id' => $tanvir->id,
            'vet_id' => $nusratProfile->user_id,
            'consult_mode' => 'online',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => $cocoTeleDate->toDateString(),
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Dietary fiber & dental checkup consultation.',
            'triage_level' => 'ROUTINE',
            'ai_triage_json' => null,
            'online_meeting_link' => 'https://meet.petshashto.bd/room/ps-coco02',
            'status' => 'confirmed',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-2026-0002',
            'appointment_id' => $cocoTeleAppt->id,
            'booking_deposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'promo_code_id' => null,
            'promo_code_snapshot' => null,
            'promo_discount' => 0,
            'vet_fee' => $nusratProfile->online_fee,
            'online_paid_amount' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT + $nusratProfile->online_fee,
            'due_at_visit_amount' => 0,
            'payment_method' => 'Nagad',
            'payment_status' => 'paid',
        ]);

        $rexTeleDate = now()->addDay();
        if ($rexTeleDate->format('D') === 'Fri') {
            $rexTeleDate = $rexTeleDate->addDay();
        }

        $rexTeleAppt = Appointment::create([
            'booking_code' => 'PS-REX03',
            'pet_id' => $rex->id,
            'owner_id' => $tanvir->id,
            'vet_id' => $mahmudProfile->user_id,
            'consult_mode' => 'online',
            'visit_reason' => 'Dermatology / Skin Issue',
            'appointment_date' => $rexTeleDate->toDateString(),
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Persistent paw licking and mild ear redness since yesterday.',
            'triage_level' => 'URGENT',
            'ai_triage_json' => null,
            'online_meeting_link' => 'https://meet.petshashto.bd/room/ps-rex03',
            'status' => 'confirmed',
        ]);
        PromoCodeRedemption::create([
            'promo_code_id' => $paws50->id,
            'user_id' => $tanvir->id,
            'appointment_id' => $rexTeleAppt->id,
            'discount_amount' => 50,
            'created_at' => now()->subHours(2),
        ]);
        Invoice::create([
            'invoice_no' => 'INV-2026-0003',
            'appointment_id' => $rexTeleAppt->id,
            'booking_deposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'promo_code_id' => $paws50->id,
            'promo_code_snapshot' => $paws50->code,
            'promo_discount' => 50,
            'vet_fee' => $mahmudProfile->online_fee,
            'online_paid_amount' => (PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT - 50) + $mahmudProfile->online_fee,
            'due_at_visit_amount' => 0,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);

        // 10. Completed Consultations (Milo -2d locked Care Plan + Bella < 24h amendable Rx + Bella Vet-cancelled refund)
        $miloCompletedAppt = Appointment::create([
            'booking_code' => 'PS-MILO00',
            'pet_id' => $milo->id,
            'owner_id' => $farhana->id,
            'vet_id' => $mahmudProfile->user_id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Dermatology / Skin Issue',
            'appointment_date' => now()->subDays(2)->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Localized chin acne and mild shedding.',
            'triage_level' => 'ROUTINE',
            'ai_triage_json' => null,
            'online_meeting_link' => null,
            'status' => 'completed',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-2026-0000',
            'appointment_id' => $miloCompletedAppt->id,
            'booking_deposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'promo_code_id' => null,
            'promo_code_snapshot' => null,
            'promo_discount' => 0,
            'vet_fee' => $mahmudProfile->clinic_fee,
            'online_paid_amount' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'due_at_visit_amount' => $mahmudProfile->clinic_fee,
            'payment_method' => 'bKash',
            'payment_status' => 'paid',
        ]);
        $miloRecord = MedicalRecord::create([
            'appointment_id' => $miloCompletedAppt->id,
            'pet_id' => $milo->id,
            'vet_id' => $mahmudProfile->user_id,
            'recorded_weight_kg' => 3.70,
            'temperature_c' => 38.5,
            'shorthand_notes' => 'Mild feline chin comedones; switch plastic bowls to ceramic.',
            'soap_subjective' => 'Owner noticed black specks on Milo chin over 4 days.',
            'soap_objective' => 'Mild chin folliculitis without deep pyoderma; normal vitals.',
            'soap_assessment' => 'Uncomplicated feline chin acne.',
            'soap_plan' => 'Topical chlorhexidine wipe BD x 5 days; avoid beta-lactams.',
            'safety_warnings' => 'Avoid Penicillin/Amoxicillin antibiotics due to recorded allergy.',
            'rx_items' => [
                [
                    'medicine' => 'Chlorhexidine 2% Vet Wipes',
                    'dosage' => 'Topical wipe',
                    'frequency' => 'Twice daily (BD)',
                    'duration' => '5 days',
                    'notes' => 'Clean chin gently after meals',
                ],
            ],
            'care_plan_days' => 5,
            'care_plan_diet' => 'Serve food in stainless steel or ceramic shallow bowls.',
            'care_plan_red_flags' => ['Swollen bleeding chin', 'Loss of appetite > 24h'],
            'ai_source' => null,
            'follow_up_date' => null,
            'vet_signed_at' => now()->subDays(2),
            'amended_at' => null,
        ]);
        $miloRecord->syncCarePlanTasks([
            ['id' => null, 'time_of_day' => 'Morning', 'task_text' => 'Wipe chin gently with Chlorhexidine pad'],
            ['id' => null, 'time_of_day' => 'Evening', 'task_text' => 'Repeat chin clean after dinner and dry softly'],
            ['id' => null, 'time_of_day' => 'Anytime', 'task_text' => 'Wash ceramic food and water bowls daily'],
        ]);

        $bellaCompletedAppt = Appointment::create([
            'booking_code' => 'PS-BELA01',
            'pet_id' => $bella->id,
            'owner_id' => $farhana->id,
            'vet_id' => $mahmudProfile->user_id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Sudden Illness',
            'appointment_date' => now()->toDateString(),
            'time_window' => 'Evening (5PM-9PM)',
            'symptoms' => 'Mild sneezing and watery left eye.',
            'triage_level' => 'URGENT',
            'ai_triage_json' => null,
            'online_meeting_link' => null,
            'status' => 'completed',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-2026-0004',
            'appointment_id' => $bellaCompletedAppt->id,
            'booking_deposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'promo_code_id' => null,
            'promo_code_snapshot' => null,
            'promo_discount' => 0,
            'vet_fee' => $mahmudProfile->clinic_fee,
            'online_paid_amount' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'due_at_visit_amount' => $mahmudProfile->clinic_fee,
            'payment_method' => 'Card',
            'payment_status' => 'paid',
        ]);
        $bellaRecord = MedicalRecord::create([
            'appointment_id' => $bellaCompletedAppt->id,
            'pet_id' => $bella->id,
            'vet_id' => $mahmudProfile->user_id,
            'recorded_weight_kg' => 2.90,
            'temperature_c' => 38.8,
            'shorthand_notes' => 'Mild upper respiratory irritation; recheck in 3 days.',
            'soap_subjective' => 'Intermittent sneezing for 24h; eating well.',
            'soap_objective' => 'Clear serous nasal discharge, lungs clear.',
            'soap_assessment' => 'Mild feline upper respiratory irritation.',
            'soap_plan' => 'Saline mist clearing + immune support; recheck if persistent.',
            'safety_warnings' => 'Never administer human Paracetamol/Napa.',
            'rx_items' => [
                [
                    'medicine' => 'L-Lysine Vet Gel',
                    'dosage' => '250 mg PO',
                    'frequency' => 'Twice daily (BD)',
                    'duration' => '5 days',
                    'notes' => 'Mix with wet food',
                ],
            ],
            'care_plan_days' => 5,
            'care_plan_diet' => 'Warm fragrant wet food and fresh water.',
            'care_plan_red_flags' => ['Open-mouth breathing', 'Refusal of water > 12h'],
            'ai_source' => null,
            'follow_up_date' => now()->addDays(3)->toDateString(),
            'vet_signed_at' => now()->subHours(10),
            'amended_at' => null,
        ]);
        $bellaRecord->syncCarePlanTasks([
            ['id' => null, 'time_of_day' => 'Morning', 'task_text' => 'Give L-Lysine Vet Gel 250 mg with breakfast'],
            ['id' => null, 'time_of_day' => 'Evening', 'task_text' => 'Wipe eye corner with sterile saline gauze'],
        ]);

        $bellaCancelledAppt = Appointment::create([
            'booking_code' => 'PS-BELA00',
            'pet_id' => $bella->id,
            'owner_id' => $farhana->id,
            'vet_id' => $mahmudProfile->user_id,
            'consult_mode' => 'clinic',
            'visit_reason' => 'Wellness Exam',
            'appointment_date' => now()->subDays(15)->toDateString(),
            'time_window' => 'Morning (10AM-1PM)',
            'symptoms' => 'Routine wellness visit (cancelled by Clinic).',
            'triage_level' => 'ROUTINE',
            'ai_triage_json' => null,
            'online_meeting_link' => null,
            'status' => 'cancelled',
            'cancellation_reason' => 'Veterinarian emergency leave — full online deposit refunded.',
            'cancelled_by_role' => 'vet',
        ]);
        Invoice::create([
            'invoice_no' => 'INV-2026-0005',
            'appointment_id' => $bellaCancelledAppt->id,
            'booking_deposit' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'promo_code_id' => null,
            'promo_code_snapshot' => null,
            'promo_discount' => 0,
            'vet_fee' => $mahmudProfile->clinic_fee,
            'online_paid_amount' => PetshashtoTaxonomy::BOOKING_DEPOSIT_BDT,
            'due_at_visit_amount' => $mahmudProfile->clinic_fee,
            'payment_method' => 'bKash',
            'payment_status' => 'refunded',
            'refunded_at' => now()->subDays(15),
        ]);
    }
}
