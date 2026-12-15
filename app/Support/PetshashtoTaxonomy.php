<?php

namespace App\Support;

class PetshashtoTaxonomy
{
    public const SPECIES = [
        'Cat',
        'Dog',
        'Bird',
        'Rabbit/Exotic',
    ];

    public const GENDERS = [
        'Male',
        'Female',
    ];

    public const CLINIC_SERVICES = [
        'Wellness Exam',
        'Vaccination',
        'Deworming',
        'Dental Care',
        'Spay / Neuter',
        'Soft-Tissue Surgery',
        'Dermatology',
        'Diagnostics / Lab',
        'Emergency Stabilization',
        'Avian / Exotic Care',
        'Grooming & Hygiene',
    ];

    public const DISTRICTS = [
        'Dhaka' => ['Dhanmondi', 'Gulshan', 'Banani', 'Uttara', 'Mirpur', 'Mohammadpur', 'Motijheel', 'Bashundhara'],
        'Chattogram' => ['Khulshi', 'Nasirabad', 'Panchlaish', 'Agrabad', 'Halishahar'],
        'Sylhet' => ['Zindabazar', 'Amberkhana', 'Shahjalal Upashahar', 'Subidbazar'],
        'Rajshahi' => ['Shaheb Bazar', 'Upashahar', 'Motihar', 'Kazla'],
        'Khulna' => ['Sonadanga', 'Khalishpur', 'Boyra', 'Shibbari'],
    ];

    public const WORKING_DAYS = [
        'Sat',
        'Sun',
        'Mon',
        'Tue',
        'Wed',
        'Thu',
        'Fri',
    ];

    public const DEFAULT_TIME_WINDOWS = [
        'Morning (10AM-1PM)',
        'Evening (5PM-9PM)',
        'Night Tele-Slot (9PM-11PM)',
    ];

    public const PAYMENT_METHODS = [
        'bKash',
        'Nagad',
        'Card',
    ];

    public const LISTING_PLAN_MONTHLY_FEE_BDT = 1000;

    public const LISTING_PLAN_CYCLE_DAYS = 30;

    public const PREVENTIVE_CARE_TYPES = [
        'Vaccine',
        'Deworming',
        'Flea/Tick',
    ];

    public const PREVENTIVE_DUE_SOON_DAYS = 14;

    public static function speciesBadgeIcon(string $species): string
    {
        return match ($species) {
            'Cat' => 'bi-hearts',
            'Dog' => 'bi-shield-check',
            'Bird' => 'bi-feather',
            default => 'bi-stars',
        };
    }
}
