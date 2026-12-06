# Task: Discount references dashboard (Config > Marketing)

Source: `plan.md` "Next: discount references dashboard" and the user's request of 2026-12-06. The previous task
(Phase 4b, all done) is in git history (commit `f3c2761`). Work top to bottom; tick each task when done. Dev DB:
migrations are edited in place and checked with `php artisan migrate:fresh --seed`.

## Rules (answered 2026-12-06)

| Topic | Rule |
|---|---|
| Lists | Corporates, Labs (Lab to Lab), EPIC Vendors, EPIC Sister Concerns, Directors & Shareholders, Special Doctors & Medical Wards. The marketing team keeps them under **Config > Marketing**. |
| Tables | One table per list: `sh_corporates`, `sh_labs` (exists), `sh_vendors`, `sh_sister_concerns`, `sh_director_shareholders` (with `kind`: director / shareholder), `sh_special_doctor_wards` (exists, keeps `kind`: doctor / ward). |
| Fields | `code`, `name`, `is_active` (status), `address`, `phone` on every list, plus `kind` on the two lists that have one. The name is required; address and phone are optional. The code is generated on create (Numbering sequence `sh.discount_reference`, one counter per list): the list's three-letter prefix and four digits, `COR0001` corporates, `LAB` labs, `VEN` vendors, `SCN` sister concerns, `DSH` directors & shareholders, `SDW` special doctors & wards; a taken code (deleted entries included) is skipped, and the code never changes (2026-12-06, replacing a typed code). The phone may be a landline. |
| On the bill | Corporate, Vendor, Sister Concern and all three Director & Shareholder policies now take a discount reference, like Lab to Lab: the cashier picks a code or name, the bill links the record (morph) and snapshots code and name. This supersedes "No code or name for … Corporate, Sister Concern and Vendor … Director" (2026-12-05). Doctor policies keep the ID card check. |
| Directors & Shareholders | One list for all three Director-type policies (Director & Family, Shareholder & Family, Relative of Director & Shareholder); any active row of the list may be picked. |
| Delete | Soft delete, refused once a bill names the record (`DISCOUNT_REFERENCE_IN_USE`, 409): deactivate it instead, so the reports keep it. |
| Access | `sh.discount_reference.view` (list, view) and `sh.discount_reference.manage` (create, edit, activate/deactivate, delete), module Config, group Marketing; role template "Marketing". Every change is audit-logged. |

## Tasks

### A. Schema and models

- [x] 1. `DiscountReferenceType`: add `corporate`, `vendor`, `sister_concern`, `director_shareholder` with labels,
      code/name labels and morph aliases (`sh.corporate`, `sh.vendor`, `sh.sister_concern`,
      `sh.director_shareholder`); add `modelClass()`, `kindEnum()` (the kind enum or null), `slug()` /
      `fromSlug()` (the URL segment; Staff has none, it is the staff accounts).
- [x] 2. Enum `DirectorShareholderKind` (`director`, `shareholder`).
- [x] 3. Migrations `sh_corporates`, `sh_vendors`, `sh_sister_concerns`, `sh_director_shareholders` (`kind`), same
      columns as `sh_labs`; `sh_special_doctor_wards` gets `address`, `phone` and drops `remark`.
- [x] 4. Models `Corporate`, `Vendor`, `SisterConcern`, `DirectorShareholder`, sharing the trait
      `IsDiscountReference` (casts, `discountedBills()`) with `Lab` and `SpecialDoctorWard`; morph map; factories
      (with `inactive()`); `DiscountReferenceSeeder` adds sample rows for every list (outside production).

### B. Config > Marketing API

- [x] 5. Permissions `sh.discount_reference.view` / `.manage` in `SharedPermission` (module `config`, label Config,
      group Marketing); role template "Marketing" with both.
- [x] 6. Route bindings: `{discountReferenceList}` from the slug (404 for an unknown list), `{discountReference}` the
      list's record by id (deleted rows 404).
- [x] 7. `DiscountReferenceData` (code, name, kind, address, phone, is_active); `CreateDiscountReference`,
      `UpdateDiscountReference` (the code unique within the list, deleted included; `kind` required for a list
      with kinds and refused otherwise; audited with old and new values), `DeleteDiscountReference` (soft delete,
      refused when on a bill: `DiscountReferenceInUse`, `DISCOUNT_REFERENCE_IN_USE`, 409; audited).
- [x] 8. `ListDiscountReferences` query: `filter[search]` (code, name, phone), `filter[is_active]`, `filter[kind]`;
      sorts `code`, `name` (default `name`); paginated. `DiscountReferenceRecordResource`: `id`, `list`, `code`,
      `name`, `kind` (value, label), `address`, `phone`, `is_active`, `is_used`, timestamps.
- [x] 9. Routes `GET|POST marketing/{list}`, `GET|PUT|DELETE marketing/{list}/{record}` under `erp.auth`, with the
      permissions above. Audit actions `discount_reference.created`, `.updated`, `.deleted`.

### C. On the bill

- [x] 10. `DiscountReferenceDirectory` searches and finds every list through `modelClass()`.
- [x] 11. `DiscountPolicySeeder`: `CORPORATE` → corporate (stays inactive), `SISTER_CONCERN_FAMILY` → sister concern,
      `VENDOR_FAMILY` → vendor, the three Director policies → director/shareholder. Doc comments of `PatientType`,
      `CreateInvoiceData` and `DiscountReferenceType`.

### D. Tests and docs

- [x] 12. Tests (rules only): create, edit and deactivate with audit; code unique within the list (another list may
      reuse it), kind required / refused; delete refused when on a bill, allowed otherwise; unknown list 404;
      view vs manage permission; a Vendor bill needs a vendor and snapshots it; lookup over a new list.
- [x] 13. Pint, Larastan, the Shared, Blood Bank and app tests (467 passed). `migrate:fresh --seed` still to run on the
      dev DB (blocked for the agent; run it by hand).
- [x] 14. Docs: `brief.md` §1 "as built", `plan.md` status and decisions (`workflow.md` unchanged: no billing column
      changed).

## Frontend impact (separate repo, after the backend)

- Config > Marketing menu: one list page per list (search, status and kind filters, add / edit dialog, activate /
  deactivate, delete hidden when `is_used`).
- Bill form: Corporate, Vendor, Sister Concern and Director & Shareholder policies now show the code + name search
  (the same lookup as Lab to Lab).

## Not in scope (ask first)

- Corporate contract rates (Phase 3), discount reports by reference (Phase 7), importing the lists from a file.
