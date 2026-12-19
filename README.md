# Petshashto (পেটস্বাস্থ্য) — Nationwide Veterinary Marketplace & Digital Pet Health Platform

Petshashto is a full-stack, two-sided veterinary marketplace and longitudinal pet health platform built for Bangladesh. It connects **Pet Parents** with **Veterinarians** across major cities for **In-Clinic**, **Tele-Vet**, and **Home Visit** care, while pairing slot-locked appointment booking with portable **Pet Passports**, manual-first **Digital Prescriptions**, interactive post-visit **Care Plans**, optional **Google Gemini AI** clinical support, and an **Admin** operations desk.

- **Course:** BRAC University — CSE 391 (*Programming for the Internet*, Fall 2026)
- **Author:** Md. Hasib Ali Rishad (`23101389`, Section `01`)
- **Instructor:** Muhammad Abdur Rahman AdnaN
- **Stack Highlights:** PHP 8.2 · Laravel 12 · MariaDB 10.4 / MySQL (16-table normalized InnoDB schema) · Bootstrap 5.3 CDN & Vanilla JS (zero Node/Vite build step) · Google Gemini API (`gemini-3.5-flash-lite`) with offline deterministic clinical fallbacks · 86 automated PHPUnit feature tests (`1,718` assertions)

---

## System Architecture

```mermaid
flowchart LR
    Guest["Public Visitor"] --> Web["Public Directory & Profiles"]
    Owner["Pet Parent Portal"] --> Middleware["Laravel 12 Auth & Role Middleware"]
    Vet["Veterinarian Portal"] --> Middleware
    Admin["Admin Portal"] --> Middleware
    Web --> Controllers["Controllers & Slot-Lock Transactions"]
    Middleware --> Controllers
    Controllers --> Gemini["GeminiVetService"]
    Gemini -->|"API Key Configured"| Cloud["Google Gemini API"]
    Gemini -->|"Offline / Rate-Limited"| Fallback["Clinical Fallback Engine"]
    Controllers --> DB[("MariaDB 10.4 / MySQL\n16 InnoDB Tables")]
```

---

## Core Features by Role

### 1. Public Discovery & Role-Isolated Authentication (`/`, `/vets/{vet}`, `/login`, `/register`)
- **Multi-Criteria Veterinarian Directory:** Filter live active clinics by **District** (`Dhaka`, `Chattogram`, `Sylhet`, `Rajshahi`, `Khulna`) with cascading **Thana / Area**, **Species** (`Cat`, `Dog`, `Bird`, `Rabbit/Exotic`), **Care Mode** (`In-Clinic`, `Tele-Vet`, `Home Visit`), **11 Clinic Services** (`Wellness Exam`, `Vaccination`, `Deworming`, `Dental Care`, `Spay / Neuter`, `Soft-Tissue Surgery`, `Dermatology`, `Diagnostics / Lab`, `Emergency Stabilization`, `Avian / Exotic Care`, `Grooming & Hygiene`), and keyword search.
- **4 Directory Sort Modes:** `Highest Rated`, `Lowest Consultation Fee`, `Most Reviewed`, and `Most Available Today`.
- **Text-Only Clinic Cards & Dedicated Vet Profiles:** Clean structured location cards (`clinic_name`, `thana_area`, `district`, `clinic_address` — zero external map embeds or coordinate leaks) and full profile pages displaying degrees, specialties, accepted species, mode-specific fees, weekly schedule, and verified Pet Parent reviews.
- **Role-Isolated Auth & Instant Vet Onboarding:** Real email/password authentication honoring `redirect()->intended()` and `role:owner|vet|admin` middleware. Newly registered Veterinarians start immediately with an active **30-day Free Trial Listing Plan** (`slots_per_window = 3`) with no approval gate.

### 2. Pet Parent Portal (`/owner/*`)
- **Pet Passports (`/owner/pets`, `/owner/pets/{pet}`):** Full CRUD with local photo uploads (up to `2 MB`), breed, DOB/age, gender, weight, allergies, neutered status, and microchip ID. Uses smart archiving (`SoftDeletes`) with 1-click **Restore** whenever appointments, clinical records, or invoices exist, and permits hard deletion only for zero-history pets.
- **Preventive Records & Countdown Alerts:** Self-logged `Vaccine`, `Deworming`, and `Flea/Tick` entries with automated `Overdue`, `Due Soon` (`<= 14` days), and `Up-to-Date` status badges alongside vet-administered records.
- **Unified Medical Timeline & Longitudinal Weight Chart:** Reverse-chronological patient timeline merging completed Consultations, Digital Prescriptions, and Preventive Records, paired with an inline SVG weight trend graph, automated **Follow-Up Reminder Banners** with **1-Click Rebook**, and **Saved Veterinarians**.
- **Live Slot Checkout & Split Invoices (`/owner/book/{vet}`, `/invoices/{invoice}`):** Live AJAX per-Time-Window availability lookup up to 30 days ahead protected by row-level `SELECT ... FOR UPDATE` locks, automatic species compatibility checks, required book-only policy acknowledgment, deposit-only **Promo Code** redemption, auto-generated **Tele-Vet** meeting links, printable **Split Invoices**, and post-visit `1–5★` **Verified Reviews**.
- **Interactive Care Plans (`/owner/care-plans`):** Day `1..N` home recovery checklists grouped by `Morning`, `Evening`, and `Anytime` with persistent AJAX task checkoffs, diet instructions, and red-flag warning signs.
- **Support Desk (`/owner/tickets`):** Submit and track dispute or platform support tickets linked to specific appointments.

### 3. Veterinarian Portal (`/vet/*`)
- **Urgency-Sorted Patient Queue (`/vet/dashboard`):** Active appointment queue prioritized automatically by **Triage Level** (`CRITICAL` → `URGENT` → `ROUTINE`) and schedule window, with inline `Start Consultation`, `Reschedule`, `Cancel & Refund`, and `Mark No-Show` actions.
- **Manual-First Consultation Room & Digital Rx (`/vet/appointments/{appointment}`, `/prescriptions/{record}`):** Record vitals (`recorded_weight_kg`, `temperature_c`), structured SOAP clinical notes (`Subjective`, `Objective`, `Assessment`, `Plan`), multi-row **Digital Prescriptions**, dynamic `1–14` day **Care Plan** tasks, follow-up dates, and clean printable prescriptions. Includes a strict **24-hour post-sign Amendment Window**.
- **Clinic Settings & Listing Plan (`/vet/settings`, `/vet/listing`):** Configure clinic profile details, accepted species, offered services, mode fees, working days, daily Time Windows, per-window slot capacity, and stackable `৳1,000 / 30 days` **Listing Plan** renewals (`bKash`, `Nagad`, `Card`).
- **Support Desk (`/vet/tickets`):** Report booking or no-show disputes and clinic issues directly to Admin.

### 4. Admin Operations Portal (`/admin/*`)
- **Executive KPIs (`/admin/dashboard`):** Live cards for **Net Deposits Collected**, **Paid Monthly Listing Revenue** (`entry_type = 'renewal'` only, excluding complimentary grants), **Active Marketplace Counts & Species Breakdown**, and **Appointment Completion Rate**.
- **Veterinarian & Listing Governance (`/admin/vets`):** Toggle clinic directory visibility (`Active` / `Suspended`) and grant complimentary `+30 Days (Manual Grant)` Listing Plan extensions at `৳0`.
- **Deposit Promo Codes (`/admin/promos`):** Create, toggle, and safely delete flat or percentage Booking Deposit coupons with maximum BDT caps, usage limits, and expiry dates.
- **Dispute Desk & Direct Appointment Intervention (`/admin/tickets`):** Resolve support tickets and execute three direct interventions on live appointments (**Reassign Vet**, **Force-Reschedule**, or **Cancel & Refund Deposit**), with optional atomic ticket resolution in the same transaction.

---

## Monetization & Booking Policy

| Care Mode | Booking Deposit (Online) | Vet Consultation Fee | Commission | Split Invoice Behavior |
| :--- | :--- | :--- | :--- | :--- |
| **In-Clinic** | `৳100` upfront (reducible via Promo Code) | Vet's `clinic_fee` | `0%` | Deposit paid online; vet fee marked **Due at Visit** |
| **Home Visit** | `৳100` upfront (reducible via Promo Code) | Vet's `home_visit_fee` | `0%` | Deposit paid online; vet fee marked **Due at Visit** |
| **Tele-Vet** | `৳100` upfront (reducible via Promo Code) | Vet's `online_fee` | `0%` | Deposit + `online_fee` prepaid online; generates meeting link |

- **Promo Codes:** Apply strictly to the `৳100` **Booking Deposit** (`vet_fee` is never discounted by platform coupons). If a Promo Code waives the full `৳100` deposit on an In-Clinic or Home Visit booking, checkout completes cleanly with `৳0` online payment recorded as **`Promo Waived`**.
- **Veterinarian Listing Plan:** New Veterinarians receive a **30-day Free Trial**; renewals cost `৳1,000 / 30 days` and stack onto unexpired end dates. Public discovery evaluates active status live (`is_suspended = 0 AND listing_expires_at > NOW()`) with no background cron daemons required.
- **Strictly Book-Only Pet Parent Policy:** Pet Parents can book slots and review completed visits, while cancellations and reschedules go strictly through the assigned **Veterinarian** or **Admin Direct Intervention** (vet/admin cancellations automatically mark the invoice `refunded`).

---

## Google Gemini AI Workflows & Offline Fallbacks

All AI features run through `App\Services\GeminiVetService` (configured for `GEMINI_MODEL=gemini-3.5-flash-lite`) and automatically fail over to a deterministic **Clinical Fallback Engine** when `GEMINI_API_KEY` is blank, rate-limited (`429`), or offline. Every response visibly tags its source (`Gemini AI` vs. `Clinical Fallback Engine`).

| Workflow | Route | Capabilities & Safeguards |
| :--- | :--- | :--- |
| **Pre-Visit Symptom Triage** | `POST /owner/ai/triage` | Accepts English, Bengali, and Banglish symptom descriptions; classifies urgency (`CRITICAL`, `URGENT`, `ROUTINE`), recommends care mode, and triggers red-flag stabilization alerts (such as toxic `Napa`/paracetamol exposure in cats). |
| **Pet Safety & Vaccine Advisor** | `POST /owner/pets/{pet}/ai-advisor` | Covers food/plant/medicine toxicity checks and core Bangladesh immunization schedules (`TOXIC / DANGER`, `CAUTION`, `SAFE`, `ESSENTIAL VACCINE`). Uses **30-day DB caching** (`cache` table) keyed strictly by `(topic, species, normalized_query)` with zero pet-identifying fields sent in shared cached prompts and cache writes restricted to live Gemini responses. |
| **Optional Consultation Copilot** | `POST /vet/appointments/{appointment}/ai-soap` | Assists Veterinarians during active consultations by expanding brief clinical shorthand into draft SOAP notes, pet-allergy safety warnings, and starter Care Plan suggestions — strictly non-destructive and editable before signing. |

---

## Database Schema (16 Normalized InnoDB Tables)

Petshashto uses a 16-table normalized MariaDB 10.4 / MySQL schema designed strictly with portable InnoDB SQL (`VARCHAR` statuses instead of `ENUM`, `DATETIME` domain timestamps, `SELECT ... FOR UPDATE` booking transactions, `ON DELETE RESTRICT` on historical clinical/billing foreign keys, and zero database triggers, views, cron jobs, or SQL JSON functions).

| TableGroup | Tables | Responsibility |
| :--- | :--- | :--- |
| `accounts_and_pets` | `users`, `pets` | Role-scoped user accounts (`owner`, `vet`, `admin`) and soft-deletable Pet Passports |
| `vet_directory` | `vet_profiles`, `vet_accepted_species`, `vet_clinic_services`, `favorite_vets`, `vet_listing_payments` | Veterinarian clinic profiles, normalized species/service filters, favorites, and `৳1,000/mo` renewal ledger |
| `bookings_and_monetization` | `promo_codes`, `appointments`, `invoices`, `promo_code_redemptions` | Slot-locked Appointments, split Invoices, and one-time-per-user Promo Code redemptions |
| `clinical_and_support` | `medical_records`, `care_plan_tasks`, `care_plan_checkoffs`, `preventive_records`, `support_tickets` | Signed Digital Rx + SOAP records, atomic Day `1..N` Care Plan checkoffs, preventive logs, and Admin support tickets |

- **Interactive ERD:** Paste [`docs/schema.dbml`](docs/schema.dbml) into [dbdiagram.io](https://dbdiagram.io/d) to view the complete 16-table ERD across all 4 `TableGroup`s.
- **Architecture & Domain Docs:** See [`docs/adr/0001-v2-mariadb-schema-and-normalization-boundaries.md`](docs/adr/0001-v2-mariadb-schema-and-normalization-boundaries.md) and [`GLOSSARY.md`](GLOSSARY.md).

---

## Tech Stack, Design System & Project Structure

| Layer | Technology |
| :--- | :--- |
| **Backend** | PHP 8.2+, Laravel 12 |
| **Database** | MariaDB 10.4 / MySQL (`InnoDB`, `petshashto_db`); SQLite `:memory:` for automated tests |
| **Frontend** | Server-rendered Blade templates, Bootstrap 5.3 & Bootstrap Icons via CDN, Vanilla JS `fetch()`, Newsreader + DM Sans typography (*Botanical Clinical Atelier* palette) — zero Node/Vite build step |
| **AI Integration** | Google Gemini REST API (`gemini-3.5-flash-lite`) via Laravel `Http` client + deterministic offline fallback |
| **Quality & Tooling** | PHPUnit 11.5, Laravel Pint, custom live MariaDB & Gemini smoke verification scripts |

```text
petshashto-v2/
├── app/
│   ├── Http/Controllers/     # Role-isolated portal, booking, consultation & admin controllers
│   ├── Http/Middleware/      # Role isolation middleware
│   ├── Models/               # 15 domain Eloquent models & scheduling/domain helpers
│   ├── Services/             # GeminiVetService (3 AI workflows + offline clinical fallback)
│   └── Support/              # PetshashtoTaxonomy (districts, species, services, fees, windows)
├── database/
│   ├── migrations/           # 11 migrations (Laravel core + 16 domain tables)
│   └── seeders/              # DatabaseSeeder (complete Bangladesh multi-role demo dataset)
├── docs/
│   ├── adr/                  # Schema & normalization Architecture Decision Record
│   ├── schema.dbml           # 16-table DBML schema for dbdiagram.io
│   ├── check_gemini.php      # Standalone health check for all 3 Gemini AI workflows
│   └── verify_xampp_seed.php # Read-only end-to-end verification against live MariaDB
├── public/images/            # Editorial hero photography
├── resources/views/          # Layouts, components, public pages & owner/vet/admin portals
├── routes/web.php            # Complete web & AJAX endpoint routing
└── tests/Feature/            # 16 PHPUnit feature suites (86 tests)
```

---

## Local Setup Guide (Windows XAMPP — Zero Build Step)

1. Start **Apache** and **MySQL (MariaDB 10.4)** in **XAMPP Control Panel**, then create an empty database named `petshashto_db` (in phpMyAdmin or MySQL CLI).
2. Install PHP dependencies and prepare `.env` (`DB_DATABASE=petshashto_db`, `DB_USERNAME=root`, empty password; leave `GEMINI_API_KEY` blank for offline clinical fallback mode or add your own key to enable live Gemini responses):
   ```powershell
   composer install
   copy .env.example .env
   ```
3. Generate the app key, link public storage for pet/vet photos, and run migrations + seed data:
   ```powershell
   php artisan key:generate
   php artisan storage:link
   php artisan migrate:fresh --seed
   ```
4. Start the local development server and open `http://127.0.0.1:8000`:
   ```powershell
   php artisan serve
   ```

---

## Seeded Demo Accounts & Promo Codes

All seeded accounts share the password **`password`**:

| Role | Email | Location / Listing State | Seeded Scenarios |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@petshashto.bd` | Banani, Dhaka | Executive KPIs, Vet moderation, Promo Codes, Dispute Desk (`TKT-1042A`, `TKT-2088B`) |
| **Pet Parent** | `farhana@petshashto.bd` | Dhanmondi, Dhaka | **Milo** (Cat — weight trend, Day `1–5` Care Plan, due-soon vaccine, today's `CRITICAL` visit), **Bella** (Cat — overdue deworming, `<24h` Digital Rx & active Follow-Up Banner), **Rio** (Archived Bird — 1-click Restore) |
| **Pet Parent** | `tanvir@petshashto.bd` | Uttara, Dhaka | **Rex** (Dog — unreviewed completed visit `PS-REX01`, `PAWS50` Tele-Vet visit `PS-REX03`, `no_show` `PS-REX00`), **Coco** (Rabbit/Exotic — confirmed Tele-Vet `PS-COCO02` with expired Vet) |
| **Veterinarian** | `mahmud@petshashto.bd` | Dhanmondi, Dhaka (`Active`, `+24d`) | Dhanmondi Pet Care & Wellness Center; patient queue + recent `<24h` Digital Rx |
| **Veterinarian** | `farzana@petshashto.bd` | Gulshan, Dhaka (`Active`, `+18d`) | Gulshan Companion & Exotic Vet; Exotics & Surgery across all 4 species |
| **Veterinarian** | `rafiq@petshashto.bd` | Zindabazar, Sylhet (`Trial`, `+22d`) | Sylhet Paws & Pet Health Point; lowest consultation fee (`৳450` / `৳300`) |
| **Veterinarian** | `nusrat@petshashto.bd` | Khulshi, Chattogram (`Expired`, `-5d`) | Hidden from public discovery; existing confirmed Appointment `PS-COCO02` remains accessible |
| **Veterinarian** | `kamrul@petshashto.bd` | Motijheel, Dhaka (`Suspended`) | Paused by Admin moderation; hidden from public discovery |

**Seeded Promo Codes:**
- `PAWS50` — Flat `৳50` off the `৳100` Booking Deposit (`Active`)
- `FREE100` — `100%` off up to `৳100` full Booking Deposit waiver (`Active`)
- `OLD20` — `20%` discount coupon (`Expired` 10 days ago, tests rejection)

---

## Testing & Verification Gates

1. **Automated Feature Test Suite (`86` tests / `1,718` assertions across 16 files, SQLite `:memory:`, offline-safe):**
   ```powershell
   php artisan test
   ```
2. **Code Style Check (Laravel Pint):**
   ```powershell
   php vendor/bin/pint --test app/ database/ docs/ resources/ routes/ tests/
   ```
3. **Read-Only Live XAMPP MariaDB 10.4 Verification (run after `php artisan migrate:fresh --seed`):**
   ```powershell
   php docs/verify_xampp_seed.php
   ```
4. **Gemini AI Workflows & Fallback Health Check:**
   ```powershell
   php docs/check_gemini.php
   ```
