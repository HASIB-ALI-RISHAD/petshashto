---
status: accepted
---

# v2 MariaDB 10.4 Basic-SQL Schema & Normalization Boundaries

Petshashto v2 targets stock Windows XAMPP (MariaDB 10.4.32, InnoDB) with zero background cron daemons or MySQL 8-only features. We locked a 16-table schema using only basic InnoDB SQL (`VARCHAR` instead of `ENUM`, `DATETIME` for domain timestamps, `SELECT ... FOR UPDATE` transactions, zero triggers/views/SQL JSON functions), normalizing queryable or atomically mutated relations (`vet_accepted_species`, `vet_clinic_services`, `care_plan_tasks`, `care_plan_checkoffs`, `promo_code_redemptions`) while keeping document-scoped blobs (`rx_items`, `ai_triage_json`, `care_plan_red_flags`, `available_windows`) as Eloquent-cast `TEXT` columns.

## Considered Options

- **Store species/services and Care Plan checkoffs as JSON columns on `vet_profiles` / `medical_records`:** Rejected because MariaDB 10.4 lacks multi-valued JSON indexes for fast discovery filtering and full-JSON updates cause race conditions on concurrent Care Plan checkbox toggles or 24-hour Vet amendments.
- **Normalize `rx_items` into a `prescription_items` table and store a mutable `listing_status = 'expired'` column:** Rejected because Digital Rx rows are always read, printed, and amended as one document (never queried across patients), and a stored `expired` column goes stale without a scheduled cron job on local XAMPP.
- **Keep v1 `ON DELETE CASCADE` on clinical/billing foreign keys:** Rejected because `pets` uses `SoftDeletes` whenever clinical or billing history exists; `ON DELETE RESTRICT` enforces at the database layer that historical Appointments, Invoices, and Vet KPIs can never be accidentally cascaded away.

## Consequences

- Public Veterinarian discovery derives expiry live (`is_suspended = 0 AND listing_expires_at > NOW()`) with zero cron setup.
- All 16 domain tables stay cleanly expressible in basic InnoDB SQL and `docs/schema.dbml`, and `preventive_records` matches `GLOSSARY.md` 1:1.
- Application code must soft-delete `pets` with history (hard-deleting only zero-history pets, which cascades `preventive_records`) and block hard-deleting `promo_codes` once redemptions exist.
