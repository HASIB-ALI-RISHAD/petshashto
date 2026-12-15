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

    public const BOOKING_DEPOSIT_BDT = 100;

    public const BOOKING_HORIZON_DAYS = 30;

    public const PROMO_DISCOUNT_TYPES = [
        'flat',
        'percent',
    ];

    public const PROMO_WAIVED_PAYMENT_METHOD = 'Promo Waived';

    public const CONSULT_MODES = [
        'clinic',
        'online',
        'home',
    ];

    public const VISIT_REASONS = [
        'Sudden Illness',
        'Wellness Exam',
        'Vaccination / Booster',
        'Deworming / Parasite Care',
        'Dermatology / Skin Issue',
        'Surgery / Spay-Neuter Consult',
        'Follow-up',
    ];

    public const APPOINTMENT_STATUSES = [
        'confirmed',
        'in_progress',
        'completed',
        'cancelled',
        'no_show',
    ];

    public const ACTIVE_SLOT_STATUSES = [
        'confirmed',
        'in_progress',
        'completed',
    ];

    public const ACTIONABLE_APPOINTMENT_STATUSES = [
        'confirmed',
        'in_progress',
    ];

    public const CARE_TASK_TIMES = [
        'Morning',
        'Evening',
        'Anytime',
    ];

    public const RX_FREQUENCY_PRESETS = [
        'Once daily (OD)',
        'Twice daily (BD)',
        'Three times daily (TID)',
        'As needed (PRN)',
    ];

    public const CARE_PLAN_MIN_DAYS = 1;

    public const CARE_PLAN_MAX_DAYS = 14;

    public const CARE_PLAN_DEFAULT_DAYS = 5;

    public const RX_AMENDMENT_WINDOW_HOURS = 24;

    public const FOLLOW_UP_OVERDUE_WINDOW_DAYS = 14;

    public const FOLLOW_UP_UPCOMING_WINDOW_DAYS = 7;

    public const DIRECTORY_SORTS = [
        'rating',
        'lowest_fee',
        'most_reviewed',
        'available_today',
    ];

    public const TRIAGE_LEVELS = [
        'CRITICAL',
        'URGENT',
        'ROUTINE',
    ];

    public const AI_ADVISOR_TOPICS = [
        'food_plant_medicine',
        'vaccine_schedule',
    ];

    public const AI_ADVISOR_VERDICTS = [
        'TOXIC / DANGER',
        'CAUTION',
        'SAFE',
        'ESSENTIAL VACCINE',
    ];

    public const AI_ADVISOR_CACHE_DAYS = 30;

    public const AI_SOURCES = [
        'gemini',
        'fallback',
    ];

    public const SUPPORT_TICKET_CATEGORIES = [
        'Booking / No-Show Dispute',
        'Deposit / Refund Issue',
        'Clinic / Profile Issue',
        'Bug Report',
        'Feature Request',
    ];

    public const SUPPORT_TICKET_STATUSES = [
        'open',
        'in_progress',
        'resolved',
    ];

    public const ADMIN_INTERVENTION_ACTIONS = [
        'reassign_vet',
        'force_reschedule',
        'cancel_refund',
    ];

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
