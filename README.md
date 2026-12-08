# Petshashto v2 — Nationwide Veterinary Marketplace (Bangladesh)

**BRAC University CSE 391 (*Programming for the Internet*, Fall 2026)**
Author: **Md. Hasib Ali Rishad** (ID: `23101389`, Section `01`)

Petshashto v2 is built with **PHP 8.2, Laravel 12, MariaDB 10.4 / MySQL (`petshashto_db`), Bootstrap 5.3 CDN, and Vanilla JS** — zero Node/Vite builds required, designed to run out of the box on stock Windows XAMPP.

---

## Phase 0 Scope (Viva 1 Deliverable)

Phase 0 implements the foundational **Botanical Clinical Atelier** editorial design system, database schema, and three vertical slices ready for live demonstration:

1. **User Management (`Login`, `Register`, `Logout`, & Role Isolation):**
   - Real email/password authentication across **Pet Parent** (`owner`), **Veterinarian** (`vet`), and **Admin** (`admin`) portals with `redirect()->intended()` support and strict `403` cross-role isolation.
   - Zero-KYC Veterinarian signup activates immediately with a **30-day Free Trial Listing Plan**, `slots_per_window = 3`, and curated **Accepted Species**.
2. **Pet Passport CRUD, Local Photo Upload & Archive/Restore:**
   - Full **Pet Passport** creation, editing, `2 MB` local photo upload/replace/remove (with editorial species/monogram fallback), optional user-entered microchip number, hard-delete when zero history exists vs. `SoftDeletes` archiving, and 1-click **Restore**.
3. **Veterinarian Clinic Settings, Public Directory Filters & Public Profile Pages:**
   - Veterinarian `Clinic & Schedule` workspace (`/vet/settings`) for portrait uploads, text-only Clinic address cards, 3-mode consultation fees (`0%` platform commission), curated **Accepted Species** & **Clinic Services** checklists, working days, **Time Windows**, and `slots_per_window`.
   - Public homepage directory (`/`) filtering discoverable practitioners (`is_suspended = 0 AND listing_expires_at > NOW()`) by District, cascading Thana/Area, Accepted Species, Care Mode, Clinic Service, and Keyword, plus Dedicated Public Profile Pages (`/vets/{vet}`).

---

## Local Windows XAMPP Setup

1. Start **Apache** and **MySQL (MariaDB 10.4)** in XAMPP Control Panel, then create database `petshashto_db` (via phpMyAdmin or MySQL CLI).
2. Copy `.env.example` to `.env` if needed (`DB_DATABASE=petshashto_db`, `DB_USERNAME=root`, empty password) and generate the app key:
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
| **Admin** | `admin@petshashto.bd` | Marketplace overview & vet listing status |
| **Pet Parent** | `farhana@petshashto.bd` | Active pets (Milo, Bella) + 1 Archived pet (Rio) |
| **Pet Parent** | `tanvir@petshashto.bd` | Active pets (Rex, Coco) |
| **Veterinarian (Active)** | `mahmud@petshashto.bd` | Dhanmondi, Dhaka (`+24d` paid listing) |
| **Veterinarian (Active)** | `farzana@petshashto.bd` | Gulshan, Dhaka (Exotics & Surgery, `+18d`) |
| **Veterinarian (Trial)** | `rafiq@petshashto.bd` | Zindabazar, Sylhet (`+22d` free trial) |
| **Veterinarian (Expired)** | `nusrat@petshashto.bd` | Hidden from public directory (`-5d`) |
| **Veterinarian (Suspended)** | `kamrul@petshashto.bd` | Hidden from public directory (`is_suspended`) |

---

## Automated Verification

Run the Laravel PHPUnit feature test suite (runs offline on in-memory SQLite):

```bash
php artisan test
```
