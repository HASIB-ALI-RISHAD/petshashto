# Petshashto — Nationwide Veterinary Marketplace (Bangladesh)

**BRAC University CSE 391 (*Programming for the Internet*, Fall 2026)**
Author: **Md. Hasib Ali Rishad** (ID: `23101389`, Section `01`)

Petshashto is built with **PHP 8.2, Laravel 12, MariaDB 10.4 / MySQL (`petshashto_db`), Bootstrap 5.3 CDN, and Vanilla JS** — zero Node/Vite builds required, designed to run out of the box on stock Windows XAMPP.

---

## Complete v2 Architecture & Capabilities

Designed under the **Botanical Clinical Atelier** editorial design system across all 16 normalized domain tables ([docs/schema.dbml](docs/schema.dbml)):

1. **Public Discovery, Profiles & Role-Isolated Auth:**
   - Sticky editorial homepage (`/`), combinable filters (`district` + cascading `thana_area`, `species`, `mode`, `service`, keyword `q`), 4 sort modes (`Highest Rated`, `Lowest Consultation Fee`, `Most Reviewed`, `Most Available Today`), text-only Clinic cards, Dedicated Public Veterinarian Profiles (`/vets/{vet}`), and real email/password authentication (`/login`, `/register`, `/logout`) with `redirect()->intended()`.
   - Zero KYC waiting gate for new Veterinarians (immediate **30-day Free Trial Listing Plan** with `slots_per_window = 3`).
2. **Book-Only Slot Locking & Dual Monetization (`Model C` + `Model D` + `Promo Codes`):**
   - Live per-Time-Window remaining slot capacity up to 30 days ahead (`GET /vets/{vet}/availability`), Species compatibility guard, required book-only policy acknowledgment, flat `৳100` non-refundable **Booking Deposit** (`0%` Vet fee commission), deposit-only **Promo Codes** (`PAWS50`, `FREE100`), split **Invoices** (Paid Online vs. Due at Visit; Tele-Vet prepays online fee and unlocks generated meeting links), and `৳1,000/month` **Listing Plan** stacking renewals (`vet_listing_payments`).
3. **Longitudinal Pet Passports, Timeline & Interactive Care Checklists:**
   - Full Pet Passport CRUD with `2 MB` local photo uploads, non-destructive `SoftDeletes` archiving + 1-click Restore when history exists, self-logged **Preventive Records** + countdown alerts, reverse-chronological **Unified Medical Timeline**, SVG Weight Trend chart, **Follow-Up Reminder Banners** with 1-Click Rebook, interactive Day `1..N` **Care Plan** checklists (`POST /owner/care-tasks/{task}/checkoff`), and post-visit 1–5★ **Verified Reviews**.
4. **Manual-First Consultation Room & Three Gemini AI Workflows:**
   - Urgency-sorted Veterinarian Patient Queue (`CRITICAL` → `URGENT` → `ROUTINE`), `Start Consultation`, `Reschedule`, `Cancel & Refund`, `Mark No-Show`, manual SOAP + 5-field **Digital Prescription** + dynamic **Care Plan** authoring, 24-hour post-sign amendments, and clean print views (`/invoices/{invoice}`, `/prescriptions/{record}`).
   - Three centralized `GeminiVetService` workflows (**Pre-Visit Symptom Triage**, **30-day Cached Pet Safety & Vaccine Advisor**, and optional non-destructive **Consultation Copilot**) backed by deterministic offline fallbacks and transparent source badges.
5. **Admin Governance & Dispute Resolution:**
   - **Overview & KPIs** (`/admin/dashboard` with Net Deposits Collected, Paid-only Monthly Listing Revenue, Marketplace Counts & Completion Rate), **Veterinarians & Listings** (`/admin/vets` Active/Suspended toggle & `+30 Days (Manual Grant)` at `৳0`), **Promo Codes** (`/admin/promos`), and **Dispute Desk** (`/admin/tickets`) with ticket resolution and **Direct Appointment Intervention** (`Reassign Vet`, `Force-Reschedule`, `Cancel & Refund Deposit`).

---

## Local Windows XAMPP Setup

1. Start **Apache** and **MySQL (MariaDB 10.4)** in XAMPP Control Panel, then create database `petshashto_db` (via phpMyAdmin or MySQL CLI).
2. Copy `.env.example` to `.env` if needed (`DB_DATABASE=petshashto_db`, `DB_USERNAME=root`, empty password; optional `GEMINI_API_KEY`) and run:
   ```bash
   php artisan key:generate
   php artisan storage:link
   php artisan migrate:fresh --seed
   ```
3. Serve locally:
   ```bash
   php artisan serve
   ```
   Open `http://127.0.0.1:8000`.

### Demo Accounts (Password: `password`)

| Role | Email | Notes |
| :--- | :--- | :--- |
| **Admin** | `admin@petshashto.bd` | Executive KPIs, Vet moderation, Promo Codes, Dispute Desk (`TKT-1042A`, `TKT-2088B`) |
| **Pet Parent** | `farhana@petshashto.bd` | Milo (weight trend, active Day 1–5 Care Plan, CRITICAL visit), Bella (`<24h` Rx & live Follow-Up Banner), Rio (`Archived`) |
| **Pet Parent** | `tanvir@petshashto.bd` | Rex (unreviewed completed visit, `PAWS50` Tele-Vet visit, `no_show`), Coco (confirmed Tele-Vet with expired Vet) |
| **Veterinarian (Active)** | `mahmud@petshashto.bd` | Dhanmondi, Dhaka (`+24d` paid listing) |
| **Veterinarian (Active)** | `farzana@petshashto.bd` | Gulshan, Dhaka (Exotics & Surgery, `+18d` paid listing) |
| **Veterinarian (Trial)** | `rafiq@petshashto.bd` | Zindabazar, Sylhet (`+22d` free trial, lowest fee) |
| **Veterinarian (Expired)** | `nusrat@petshashto.bd` | Chattogram (`-5d` expired; hidden from search, active `PS-COCO02` accessible) |
| **Veterinarian (Suspended)** | `kamrul@petshashto.bd` | Motijheel, Dhaka (`is_suspended = true`, hidden from search) |

---

## Automated & Live Verification Gates

1. **Automated Feature Test Suite (SQLite `:memory:`, offline-safe):**
   ```bash
   php artisan test
   ```
2. **Read-Only Live XAMPP MariaDB 10.4 Gate (run right after `php artisan migrate:fresh --seed`):**
   ```bash
   php docs/verify_xampp_seed.php
   ```
3. **Gemini AI Clinical Workflows & Fallback Health Check:**
   ```bash
   php docs/check_gemini.php
   ```
4. **ERD Export:** Paste [docs/schema.dbml](docs/schema.dbml) into [dbdiagram.io](https://dbdiagram.io/d) to view the 16-table normalized ERD grouped into 4 `TableGroup` blocks.
