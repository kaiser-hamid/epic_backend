# Registration & Billing — Implementation Plan

Source: `brief.md` (scope) and `CLAUDE.md` / `README.md` (conventions). **[Qn]** points to an open question in brief §13. Build those parts as configuration data, or keep the rule behind one service method, so an answer changes data or one class rather than the schema.

## Status (2026-12-05)

| Phase | Status |
|---|---|
| 1. Patient types, discounts, test types | **Built** |
| 2. Catalog for billing | Not started. The item fields that Phase 4 needs moved into Phase 4; Phase 2 keeps the admin APIs. |
| 3. HN cards and corporate clients | Not started, needs re-scoping (HN Card is disabled and Corporate stores no company code since Phase 4b) |
| 4. Bill lines | **Built** (2026-12-05). Consumables per exam were moved out to "Next: consumables per exam". |
| 4b. Discount update, approval, partial online payment | **Built** (2026-12-05, see `task.md`; EPRS side is its Phase 5d) |
| Next: consumables per exam | **Built** (2026-12-06): needles and containers from per-exam collection settings, see below |
| Discount references dashboard (Config > Marketing) | **Built** (2026-12-06, see `task.md`); the admin discount report by reference moves to Phase 7 |
| 5. Payment methods and online invoices | **Built** (as built differs from the plan, see Phase 5) |
| 6. Corporate health packages | Not started |
| 7. Reports | Not started |
| 8. Due collection, cancellation, refunds | Cancelling an unpaid bill is built; the rest not started |
| 9. Validation and go-live | Not started |

## Ground rules for every phase

- Code lives in `modules/Shared/{Billing,TestCatalog,Patient}`. Tables use the `sh_` prefix. Migrations are edited in place on the dev DB and checked with `php artisan migrate:fresh --seed` (dev only).
- Money is integer paisa and rates are basis points (`*_bp`). Totals are computed server-side only, through `InvoicePricer` → `InvoiceCalculator`, so the preview (`POST billing/invoices/quote`) and the saved bill always agree.
- Every type, kind, group or status is a backed PHP enum cast on the model. Every bill snapshots what it was priced with (rate, discount group, the policy's rates), so a later config change never alters an issued bill.
- Request flow: Controller → Data → `can:` permission → Action (owns the transaction) → Resource. New domain errors extend `DomainException` with a `code`.
- Every config create, update and deactivate is audit-logged. Config rows are soft-deleted or deactivated, never hard-deleted.
- New permissions go in `SharedPermission` and are synced with `permissions:sync`. The Cashier / Billing viewer role templates are updated to match.
- Tests cover only business rules: the calculator, the pricer, Action guards, domain exceptions and API contracts.
- Each phase ends with Pint, Larastan, the phase's tests, and an update of the "as built" table in `brief.md` §1.

## Decisions taken (2026-11-29)

- **Patient type is an enum** (`PatientType`), not a table: the list is fixed by company policy and the code branches on it (conditional fields, due allowed). Only the discount rates, which do change, live in a table.
- **Test type is an enum** (`TestType`: Lab, Imaging, Blood Bank, Dental, Outsourcing); **departments are a table** under it. Hierarchy: Test Type › Department › Test Item. The code branches on the test type (bill copy, which module opens a record), so a new test type always comes with code anyway.
- **A Blood Bank case is opened by the test type**, no longer by a per-item category. Blood Bank has several departments, and each department has a kind: a **process** department's items open the module's record (Blood Component, Blood Bank Service), a **charge** department's items don't (bed charges, infusion, the additional donor charge). A charge line on a bill that also has a process line goes to the case with it.
- **Discount reference employee**: required for Staff/Family/Relatives, optional for the other discounted types, not allowed for General.
- **Discount rows without rates** in the CSV (Dignitaries, Corporate Customers, Concern Doctors) are seeded inactive until per-card, per-company or per-case rates exist.

## Decisions taken (2026-11-30)

- **An online save goes to the bill page** (`/billing/invoices/{id}`), which holds Refresh Invoice, Resend Link and Print. The read-only form from brief §8 was dropped.

## Decisions taken (2026-12-05)

- **Q1 Rounding:** the bill total is floored to 10 taka on every bill, with or without a discount. The cut-off is shared equally among the test lines in whole taka, the first lines taking the remainder (3 tk over 2 lines → 2 + 1); the leftover paisa stay in the discount of the first line. The urgent delivery ("D") items, consumables and other non-test lines take none. Each line's discount % is recalculated from its new discount amount. The server always recalculates; the form's own calculation is for display only.
- **Q10 Delivery:** each exam holds its normal and urgent delivery hours; an urgent line uses its urgent hours. The bill's delivery time defaults to the earliest exam line time. A line later than the bill shows its own delivery date; once the user sets the bill's time at or after every line's, no line shows one.
- **Q11 Urgent items:** D001 = exactly 1 urgent line (50 tk), D002 = exactly 2 (100 tk), D010 = 3 or more (150 tk).
- **Q12 Consumables:** not discountable, not removable, printed on the Customer Copy only, configured per exam. **The user builds consumables per exam later** (see "Next: consumables per exam"); Phase 4 doesn't add them.

## Decisions taken (2026-12-05, discount update; source `docs/discount/discount-policy-updates.csv`)

- **Patient types get a table** (`sh_patient_types`) for their name, order and `is_active`; the behaviour (fields, due allowed) stays in the `PatientType` enum. Disabled types still appear in the dropdown, greyed out, and the server refuses them. HN Card, Hospital Staff (no rates yet) and the Thesis policy are disabled. This supersedes "Patient type is an enum, not a table" (2026-11-29) for the list itself.
- **New patient types:** Lab to Lab (30 % on every discount group), Special Doctor & Medical Ward (40 % on every group), Known Customer / VIP / Political Figure (custom amount or %), Hospital Staff (disabled). **Under General Patient:** Requested Discount (custom amount or %) and Thesis Policy (disabled).
- **Custom discount:** Discount (Amt) and Discount (%) on the form fill each other on Enter; the request sends the one typed and the server computes the other. It covers every test and service line of every department (not urgent delivery items or consumables), shared in proportion to the line amounts; the 10-taka floor comes after it, so the patient gets a round payable.
- **Need backend check** = the discount is given for a record, its discount reference: Staff/Family/Relatives an active staff account (`users`, by employee id, like the marketing employee), Lab to Lab a lab (`sh_labs`), Special Doctor & Ward a special doctor or medical ward (`sh_special_doctor_wards`). The form shows a code and a name field, both searching; the bill links the picked record polymorphically (`sh_billing.discount_reference_type` / `_id`) so the discount reports group bills by it, and snapshots its code and name. Policies without a reference take none. The marketing team keeps labs and special doctors / wards under Config > Marketing (built 2026-12-06, which added corporates, vendors, sister concerns and directors & shareholders). Thesis is out of scope. The cashier can still add only a referring doctor on the fly.
- **No code or name** for Doctor, Director, Corporate, Sister Concern and Vendor: the patient shows an ID card and the cashier checks it by hand. `discount_reference_code`/`_name`, `corporate_patient_id`, `discount_doctor_id`, `discount_employee_id` and the placeholder reference list go. This supersedes "Discount reference employee" (2026-11-29).
- **Need approval** = the bill is saved with the discount, and the cash in-charge approves it afterwards. The cashier takes the money for the discounted payable (or leaves a due) and prints; the bill shows "Discount pending approval". The cash in-charge approves as is, approves with a changed amount or % (smaller, or larger by at most the bill's due), or rejects; the decision is final. Whatever is not approved becomes due. One approval per bill; the approver can't change the policy. Each discount has its own approval permission. Approver's name, time and remark are kept.
- **Online payment may be partial:** the form sends the typed Paid Amount for online bills too (Paid, Given and Change stay on the form); that is what the bKash link charges, and the rest is due or the pending discount. EPRS gets it as a separate `payable_amount`, plus a flag to show "Discount pending approval" on its invoice page. Re-sending changed bills to EPRS is out of scope.
- **Remarks:** a free-text field on every bill.

---

## Decisions taken (2026-12-06, discount references dashboard)

- **Six marketing lists** under Config > Marketing, one table each: Corporates (`sh_corporates`), Labs (`sh_labs`), EPIC Vendors (`sh_vendors`), EPIC Sister Concerns (`sh_sister_concerns`), Directors & Shareholders (`sh_director_shareholders`, `kind` director / shareholder) and Special Doctors & Medical Wards (`sh_special_doctor_wards`, `kind` doctor / ward; `remark` dropped). Every list has code, name, status, address and phone; the code is generated on create (Numbering sequence `sh.discount_reference`, one counter per list): the list's three-letter prefix and four digits, `COR0001` corporates, `LAB` labs, `VEN` vendors, `SCN` sister concerns, `DSH` directors & shareholders, `SDW` special doctors & wards; a taken code (deleted entries included) is skipped, and the code never changes.
- **On the bill:** the Corporate, Sister Concern, Vendor and all three Director & Shareholder policies now take a discount reference from their list, like Lab to Lab. This supersedes "No code or name for Doctor, Director, Corporate, Sister Concern and Vendor" (2026-12-05) for all but Doctor.
- **Delete** is a soft delete, refused once a bill names the entry (`DISCOUNT_REFERENCE_IN_USE`); deactivate it instead.
- **Access:** `sh.discount_reference.view` and `.manage` (module Config, group Marketing), role template "Marketing".

## Phase 1: Patient types, discounts, test type hierarchy (built)

Goal: a bill is raised under a patient type (enum) with that type's conditional fields; its discount comes from a policy of that type, priced per discount group from the CSV table; and items hang under Test Type › Department, with the Blood Bank case driven by test type.

### Feature 1.1: Test type › department › test item

| Change | Detail |
|---|---|
| `TestType` enum (new) | `lab`, `imaging`, `blood_bank`, `dental`, `outsourcing`. `printsOnLabCopy()` is true for Lab and Outsourcing (the sample is collected in the lab). **[Q9]** |
| `DepartmentKind` enum (new) | `process` (the test type's module works on the item: a Blood Bank process item opens a case) and `charge` (billed only). |
| `sh_departments` | `type` (lab/non_lab) is replaced by `test_type` and `kind`. `DepartmentType` is removed. |
| `sh_test_items` | `category` is removed (`TestItemCategory` is removed); an item's test type is its department's. Adds `discount_group` (`DiscountGroup`, nullable = never discounted by a policy). `discount_rate_bp` (the item's own override, 0 = never discounted) stays. **[Q4]** |
| `sh_billing_items` | `category` becomes `test_type` (snapshot) and adds `opens_record` (snapshot of the department kind) and `discount_group` (snapshot). |
| `InvoiceCategoryHandler` → `InvoiceTestTypeHandler` | `testType()` instead of `category()`. A handler runs only when the bill has at least one process line of its test type, and receives all lines of its test type. The bill's field `category_details` becomes `test_type_details`; responses send `test_types` instead of `categories`. |
| Seeders | `DepartmentSeeder` follows brief §3 with test types; Blood Bank is split into Blood Component (process), Blood Bank Service (process) and Blood Bank Charge (charge); room 900 at East Gate for each. Demo and Blood Bank items get their discount group from their department. **[Q15]** |
| Print | Lab Copy vs Non-Lab Copy follows `TestType::printsOnLabCopy()`. Each non-lab department still gets its own copy. |

### Feature 1.2: Patient type enum and its conditional fields

| Change | Detail |
|---|---|
| `PatientType` enum (new) | `general`, `hn_card`, `staff`, `corporate`, `director`, `doctor`, `sister_concern`, `vendor`, labelled as on the counter dropdown. `fields()` (all required), `fieldLabel()` and `allowsDue()` (false for Corporate). |
| `PatientTypeField` enum (new) | `hn_card_no` (HN Card; no discount until cards are configured in Phase 3), `discount_reference_code` (Corporate, Director, Sister Concern, Vendors: picked from the type's list), `corporate_patient_id` (Corporate), `discount_employee_id` (Staff only: whose discount it is, not the cashier), `discount_doctor_id` (Doctors). Each is required by its types and prohibited for the others. |
| Discount references (new) | `DiscountReferenceDirectory` contract, bound to `StaticDiscountReferenceDirectory` (sample corporates, directors and shareholders, sister concerns, vendors in PHP) until Phase 3 adds their tables. `GET /api/billing/discount-references/lookup?patient_type=&search=` (`sh.billing.create`). `CreateInvoice` refuses a code not on the type's list and snapshots its name (`discount_reference_name`). |
| `sh_patient_types`, `sh_patient_type_discount_policies` | Dropped. |
| `sh_billing` | `patient_type_id` becomes `patient_type` (string). Adds `hn_card_no`, `discount_reference_code`, `discount_reference_name`, `corporate_patient_id`, `discount_employee_id` (→ `users`), `discount_doctor_id` (→ `sh_doctors`). |
| Rules | `CreateInvoiceData` validates the fields per patient type, so the error lands on the field. `CreateInvoice` refuses a bill paid less than the payable when the type doesn't allow due (`DUE_NOT_ALLOWED`). |

### Feature 1.3: Discount policies from `docs/discount/epic_discount_policy.csv`

| Change | Detail |
|---|---|
| `DiscountGroup` enum (new) | The CSV columns: `pathology_regular`, `pathology_special`, `imaging`, `ct_mri`, `vaccination`, `physiotherapy`, `daycare`, `blood_bank`, `outsourcing`. |
| `sh_discount_policies` | One row per CSV row: `sort_order` (SL), `code`, `name` (Particulars), `patient_type`, one nullable `*_bp` column per discount group (null = not discounted), `is_active`. `rate_bp` is gone. |
| `DiscountPolicySeeder` (new) | The 14 CSV rows plus "General Patient" (25% on Pathology Regular, Pathology Special, Imaging, MRI & CT Scan; brief §2 a). Row mapping: 1–3 Director & Shareholder; 4–6 and 14 Doctors; 7–9 Staff; 10 Sister Concern; 11 Vendors; 12 HN Card; 13 Corporate. Rows 12–14 are inactive (no rates yet). Matched on `code`; an edited row is left alone. **[Q2][Q3]** |
| Pricing | The chosen policy must be active and of the bill's patient type (`DISCOUNT_POLICY_NOT_ALLOWED`). Line rate = the item's own override, else the policy's rate for the item's discount group, else 0. Lines are rounded half up to the paisa; the payable's rounding is unchanged until Phase 4. |
| `sh_billing_discounts` | One per bill: `name`, `rates` (jsonb snapshot: group → bp), `amount`. |
| API | `GET billing/patient-types` returns each type with its label, required and optional fields, `allows_due`, and its active policies with their rate per group. |

### Tests

- Calculator: rate per discount group; an item without a group gets 0; the item override wins; no policy means no discount.
- `CreateInvoice`: a policy of another patient type is refused; a Corporate bill with due is refused; HN card / Corporate / Staff fields are required, and prohibited on General; the discount snapshot survives a policy edit.
- Blood Bank: a bill with a process item opens a case; a bill with only charge items (additional donor charge) opens none and takes no `test_type_details`.

**Done when** every active patient type bills correctly in quote and save, and the existing billing and Blood Bank tests pass on the new model.

---

## Phase 2: Catalog admin (exam setup, billing scope; test items and departments built)

Goal: staff maintain the catalog and the discount table through the API. The item fields themselves (`short_name`, `kind`, delivery hours, `gender`, the urgent line range, `old_rate`, `vat_rate_bp` and the collection settings) and the needle/container seeds are already built (Phase 4 and "consumables per exam").

- **Built (2026-12-07)**, under the frontend's Diagnostic System > Configuration menu ("Exams" on screen):
  - `GET/POST /api/catalog/test-items`, `GET/PUT /api/catalog/test-items/{id}`, `GET /api/catalog/test-items/department-options` and `/container-options` (`sh.test_item.view` / `.create` / `.update`). PUT takes every field; `code` and `kind` never change.
  - `GET/POST /api/catalog/departments`, `PUT /api/catalog/departments/{id}` (`sh.department.view` / `.create` / `.update`). `code` never changes; `test_type` and `kind` are fixed once the department has items; a rename is copied to its items' `department_name`.
  - Rules (`TestItemAttributes`): unique code (deleted items included, case ignored); an active department when it is set or changed; delivery hours, gender and collection settings on exams only; `urgent_min_lines` required (max not below it) on `urgent_delivery` items only; `consumable_role` required on consumables only; an exam's `container_item_id` an active consumable with role `container`; at most one active `needle` and one active `child_needle` item.
  - No delete: items and departments are deactivated. Audit actions `test_item.created/updated`, `department.created/updated`. Rate limiter `catalog-write`.
- Still to do: department rooms per branch (`sh_department_rooms`) and the discount table (`sh.discount_policy.manage`: edit a policy's rates, activate/deactivate).
- Known gap: `sh_billing_items` keeps no copy of an item's name, so a renamed item shows its new name on old bills' reprints.

## Phase 3: HN cards and corporate clients

Goal: the inactive discount rows get their rates per card and per company. Since Phase 4b the HN Card type is disabled and Corporate bills carry no company code (the ID card is checked by hand), so this phase needs re-scoping before it starts.

- `sh_hn_cards`: `card_no` (unique), `holder_name`, `phone`, its own rate per discount group, `valid_from`, `valid_until`, `is_active` **[Q6]**. The bill's `hn_card_no` must match an active card in validity (`HN_CARD_INVALID`), and the card's rates price the bill.
- Corporate rates (default 30% pathology, 20% imaging) and per-company contracts **[Q7]**.
- Concern Doctors' special rate: per case, with approval **[Q5]**.
- API: lookups for the counter, admin with audit.

## Phase 4: Bill lines (rounding, delivery, urgent, print) (built)

Goal: the server times each line's delivery, checks the urgent delivery item, and floors the payable into the line discounts. The print shows the result. Consumables per exam are not part of this phase (see "Next: consumables per exam"). Its task list is in git history (commit `33eeeb3`).

### 4.1 Catalog fields (moved from Phase 2)

| Change | Detail |
|---|---|
| `TestItemKind` enum (new) | `exam` (has a delivery time and status), `consumable` (needle, tube, container; used once consumables per exam are built), `urgent_delivery` (D001/D002/D010), `service` (charges and other non-test items, e.g. Blood Bank items). |
| `sh_test_items` | Adds `short_name`, `kind` (default `exam`), `normal_delivery_hours`, `urgent_delivery_hours` (nullable; null = no delivery time), `gender` (nullable = both), `urgent_min_lines`, `urgent_max_lines` (urgent delivery items only; null max = no upper limit). |
| Seeds | `D001` (exactly 1 urgent line, 50 tk), `D002` (exactly 2, 100 tk), `D010` (3 or more, 150 tk) as urgent delivery items, non-discountable. Demo lab and imaging items get normal and urgent delivery hours by department; Blood Bank items become `service`. |
| Lookup | `test-items/lookup` returns `kind`, `discount_group` and the delivery hours. |

### 4.2 Rounding into line discounts

- The payable is **floored** to the 10 taka below (1,963.40 → 1,960) on every bill, with or without a discount policy.
- The cut-off becomes extra discount, shared by `RoundingDiscountAllocator` among the **test lines** in bill order: exam lines, not the urgent delivery ("D") items, consumables or services. Its whole taka are shared equally, the first lines taking one taka more each until the remainder is used up (3 tk over 2 lines → 2 + 1). The leftover paisa stay in the first line's discount. A line never drops below 0 net; what it can't take passes to the next line. A bill with no test line shares the cut-off among its other non-consumable lines the same way.
- Each line stores its share in `rounding_discount_amount`, which is part of its `discount_amount`, so the line discounts add up to the bill's `discount_amount`. The line's `discount_rate_bp` is recalculated from its final discount (discount ÷ amount, half up to the basis point), so the line shows e.g. 25.20% instead of 25%. The policy's own rates stay in the `sh_billing_discounts` snapshot, and `sh_billing_discounts.amount` keeps only the policy part, so the discount reports can leave rounding out.
- The form may run the same calculation for display, but the quote and the save always recalculate everything from the catalog; the client sends no amounts.
- `rounding_amount` is removed from `sh_billing`, the calculator, the API and the print. The EPRS payload keeps `rounding_amount: 0`, so EPRS doesn't change.

### 4.3 Delivery time

- Each exam line gets `delivery_at` = billing time + the item's normal hours, or + its urgent hours when the line is urgent (the normal hours when the exam has no urgent hours). Items without hours get none.
- The bill's `delivery_at` defaults to the earliest exam line time (urgent lines counted at their urgent time). The user may send another time (today or later). A bill with no timed line still needs a `delivery_at`, as today.
- A line whose time is later than the bill's shows its own: `Test B (delivery time: 18/10/2026 8:00pm)`. When the user sets the bill's time at or after every line's, no line shows one. The API returns `shows_delivery_time` per line, so the form and the print show the same thing.

### 4.4 Delivery status and the urgent delivery item

- Each exam line has a `delivery_status` (`DeliveryStatus`: `normal` default, `urgent`). Other kinds have none (null), and sending `urgent` for them is refused.
- At most one urgent delivery item on a bill, quantity 1. The number of urgent lines must fall within its `urgent_min_lines`–`urgent_max_lines` (D001 exactly 1, D002 exactly 2, D010 3 or more); no urgent line without a D item; no D item without an urgent line.
- A mismatch comes back as a warning on the quote (`warnings: [{code: URGENT_DELIVERY_MISMATCH, message}]`), and save refuses it (`UrgentDeliveryMismatch`, 422).

### 4.5 Print

- Lab Copy heading `Department: Pathology (Sample Collection)`, Non-Lab heading `Department: X-Ray (Room no.: 602)`.
- Lines show `(delivery time: …)` when later than the bill and `(Urgent)` when urgent.
- The Lab and Non-Lab copies list exam and service lines only; the D item (and, later, consumables) print on the Customer Copy only.
- The Customer Copy drops the Rounding row; each line's discount % is the recalculated one.

### Tests

- Calculator: floor to 10 taka with and without a policy; the equal whole-taka split (3 tk over 2 lines → 2 + 1) and the paisa in the first line's discount; D items and services take none; spill past a line at 0 net; the recalculated discount %; no rounding when already round; line discounts sum to the bill discount.
- Pricer: line delivery times, urgent hours on an urgent line; the bill default is the earliest exam line; `shows_delivery_time` only for a line later than the bill.
- Urgent rule: each mismatch case from brief §6 (quote warns, save refuses); urgent on a non-exam line is refused.
- Print: the delivery suffix appears only for a line later than the bill; headings.

## Phase 4b: Discount update, approval, partial online payment

Goal: the counter offers the discounts of `docs/discount/discount-policy-updates.csv`; a policy may be given for a record (its discount reference) and/or need the cash in-charge's approval; custom discounts are typed as amount or %; online bills may charge part of the payable. Decisions: "Decisions taken (2026-12-05, discount update)". Task list: `task.md`.

### 4b.1 Patient types and policies

| CSV row | Patient type | Policy (code) | Approval | Reference |
|---|---|---|---|---|
| General Patient | General | `GENERAL` 25 % (exists) | – | – |
| Requested Discount | General | `REQUESTED` custom | `requested` | – |
| Thesis Policy | General | `THESIS` **disabled**, no rates | – | – (out of scope) |
| Staff/Family/Relatives | Staff | `EMPLOYEE_*` ×3 (exist) | `staff` | `staff` |
| Doctor | Doctors | 3 policies (exist); `CONCERN_DOCTOR_SPECIAL` stays disabled | – | – |
| Corporate Patient | Corporate | `CORPORATE` disabled (no rates; no due as today) | – | – |
| Lab to Lab | **Lab to Lab** (new) | `LAB_TO_LAB` 30 % on every group | – | `lab` |
| Epic Sister Concern | Sister Concern | exists | `sister_concern` | – |
| Epic Vendor and Service Provider | Vendor | exists | `vendor` | – |
| Special Doctor & Medical Ward | **Special Doctor & Medical Ward** (new) | `SPECIAL_DOCTOR_WARD` 40 % on every group | – | `special_doctor_ward` |
| Known Customer / VIP / Political Figure | **Known Customer / VIP / Political Figure** (new) | `KNOWN_CUSTOMER` custom | `known_customer` | – |
| Director & Shareholder | Director | 3 policies (exist) | – | – |
| Hospital Staff | **Hospital Staff** (new, **disabled**) | `HOSPITAL_STAFF` disabled, no rates | – | – |
| (not in CSV) | HN Card **disabled** | `DIGNITARY` disabled | – | – |

| Change | Detail |
|---|---|
| `PatientType` enum | New cases `lab_to_lab`, `special_doctor`, `known_customer`, `hospital_staff`. `fields()` keeps only `hn_card_no` (HN Card); `allowsDue()` unchanged (Corporate no due). |
| `sh_patient_types` (new) | `code` (enum value, unique), `name`, `sort_order`, `is_active`. Seeded by `PatientTypeSeeder` in the CSV order, HN Card last; HN Card and Hospital Staff inactive. |
| `sh_discount_policies` | Adds `is_custom` (amount/% typed on the bill; no group rates), `reference_type` (`DiscountReferenceType`, nullable), `approval` (`DiscountApproval`, nullable: `staff`, `sister_concern`, `vendor`, `requested`, `known_customer`; each maps to a permission). Seeder rows per the table above. |
| API | `GET billing/patient-types` returns every type in order with `is_active`, and per active policy `is_custom`, `reference` (its type with the code and name labels) and `requires_approval`. Quote and save refuse an inactive type (`PATIENT_TYPE_INACTIVE`) and keep refusing an inactive or foreign policy (`DISCOUNT_POLICY_NOT_ALLOWED`). |
| Removed | `discount_reference_code`, `discount_reference_name`, `corporate_patient_id`, `discount_employee_id`, `discount_doctor_id` (bill columns, fields, rules, audit); `DiscountReferenceDirectory`, `StaticDiscountReferenceDirectory`, `DiscountReference`, `GET billing/discount-references/lookup`. |

### 4b.2 Member lists (backend check)

- `DiscountReferenceType` enum: `staff` (Employee Code / Name, `users`, morph `sh.user`), `lab` (Lab Code / Name, `sh_labs`, morph `sh.lab`), `special_doctor_ward` (Doctor / Ward Code / Name, `sh_special_doctor_wards`, morph `sh.special_doctor_ward`).
- `sh_labs`: `code` (unique), `name`, `address`, `phone`, `is_active`, soft deletes. `sh_special_doctor_wards`: `kind` (`SpecialDoctorWardKind`: doctor, ward), `code` (unique), `name`, `remark`, `is_active`, soft deletes. `DiscountReferenceSeeder` adds sample rows outside production. Maintenance is the marketing team's dashboard (later).
- `GET billing/discount-references/lookup?discount_policy_id=&search=` (`sh.billing.create`): up to 20 active records of the policy's reference type whose code or name contains the search (case-insensitive), an exact code first (`DiscountReferenceDirectory`): `{id, code, name}`.
- Save: `discount_reference_id` is required when the policy has a reference type and prohibited otherwise; an inactive or unknown record is refused (`DISCOUNT_REFERENCE_NOT_FOUND`, 422). `sh_billing` keeps the morph (`discount_reference_type`, `discount_reference_id`; `Billing::discountReference()`, `Lab`/`SpecialDoctorWard::discountedBills()`); `sh_billing_discounts` keeps `reference_type`, `reference_code`, `reference_name` as billed.

### 4b.3 Custom discount (amount or %)

- For a custom policy the bill sends exactly one of `custom_discount_amount` (paisa) or `custom_discount_rate_bp`; both are prohibited for other policies. The quote takes the same fields.
- Base = the amount of the bill's discountable lines: exam and service lines of every department, not urgent delivery items, consumables or items whose own override is 0 (never discounted). A rate gives amount = base × rate, half up to the paisa; an amount gives the rate for display. The discount can't exceed the base.
- `ProportionalDiscountAllocator` shares it in proportion to the line amounts, in whole taka, the leftover taka to the first lines and the paisa to the first line, never past a line's amount. Then the payable is floored to 10 taka as in Phase 4.
- The quote returns the computed amount and rate so the form can fill the other field.

### 4b.4 Discount approval

- **On save:** a policy with an `approval` saves its discount as pending: `sh_billing_discounts` gets `approval` (snapshot), `approval_status` (`DiscountApprovalStatus`: `not_required`, `pending`, `approved`, `rejected`), `requested_amount` (the policy part as saved), `approved_amount`, `decided_by` (→ `users`), `decided_at`, `decision_remark`. `amount` stays the policy part now in force. Payment, print and module records work as for any bill.
- **Permissions:** `sh.billing.discount.approve.staff`, `.sister_concern`, `.vendor`, `.requested`, `.known_customer`, granted per branch. `DiscountApproval::permission()` maps each.
- **List:** `GET billing/discount-approvals?filter[status]=pending|approved|rejected` (default pending), the session branch's bills whose approval the user may decide, newest first, paginated: invoice no, patient, patient type, policy, member, subtotal, requested and approved discount, payable, paid, due, cashier, billed at, decision.
- **Decide:** `POST billing/invoices/{id}/discount/approve` with optional `amount` or `rate_bp` (the changed discount, one of them) and optional `remark`; `POST billing/invoices/{id}/discount/reject` with a required `remark`. Under a row lock:
  - the bill must be active and its discount pending (`DISCOUNT_ALREADY_DECIDED`), and the user must hold the approval's permission in the bill's branch (Policy, 403);
  - a changed discount may be smaller or larger; larger by at most the due, so the new payable never drops below what is committed (`paid_amount`, or the link amount `online_payable_amount` when larger) (`DISCOUNT_EXCEEDS_DUE`), and never past the base;
  - the lines are repriced: the new policy part is shared in proportion to each line's requested policy discount (whole taka, leftover to the first lines, paisa to the first line), so lines the policy left at 0 stay at 0; reject sets it to 0. The 10-taka floor is redone. The bill's `discount_amount`, `amount` and `payment_status` (Paid or Due from what is paid; an online bill still waiting for its link amount keeps its status) are updated;
  - audit `billing.invoice_discount_approved` / `billing.invoice_discount_rejected` with old and new amounts per line.
- **Print:** while pending, the Customer Copy shows "Discount pending approval" under the discount; after the decision the figures are final.
- **API:** the invoice resource returns `discount.approval_status`, the requested and approved amounts, the decider and remark; report delivery (a later module) uses it with the due.

### 4b.5 Partial online payment

- On an online bill `paid_amount` in the request is the amount the link charges (more than 0, at most the payable); it is saved as `sh_billing.online_payable_amount` (check: ≤ `amount`), while `paid_amount` stays 0 until EPRS reports money. The rest is due, so Corporate (no due) must still charge the whole payable.
- The form sends the typed Paid Amount for online bills too. The EPRS payload adds `payable_amount` = `online_payable_amount` (what the link charges) and `discount_pending_approval` (EPRS shows "Discount pending approval" on its invoice page); `total_amount` stays the bill's payable, so the lines still add up.
- Recording a gateway payment caps it at `online_payable_amount`. Status: below it → `partially_paid`; at it → `paid` when nothing is left, else `due`. `awaitsOnlinePayment()` and Refresh/Resend use `paid_amount < online_payable_amount`. Print waits until the link amount is in.
- Out of scope: re-sending a bill whose totals changed after an approval decision (EPRS would answer `INVOICE_CONFLICT`); Resend Link on such a bill is left as it is for now.

### 4b.6 Remarks

- `sh_billing.remarks` (text, at most 1,000 characters, optional) on create; returned by the invoice resource and the audit log. Not printed.

### Tests

- Patient types: an inactive type and an inactive policy are refused; the list returns disabled types.
- Member check: required with a listed policy, prohibited otherwise; unknown or inactive code refused; name kept on the bill; lookup endpoint.
- Custom discount: amount and % give the same split; proportional whole-taka shares with the floor after; D items and never-discounted items excluded; more than the base refused.
- Approval: save leaves it pending; approve as is; approve smaller (due grows) and larger (up to the due; past it refused); reject (all becomes due); decided twice refused; wrong permission or branch refused; the list shows only the user's approvals.
- Online: partial link amount saved and sent as `payable_amount`; the status after the link is paid with a due left; Corporate partial refused.

## Discount references dashboard (built 2026-12-06)

Config > Marketing, per "Decisions taken (2026-12-06, discount references dashboard)"; task list in git history.

- API `/api/marketing/{list}` with `{list}` = `corporates`, `labs`, `vendors`, `sister-concerns`, `director-shareholders`, `special-doctor-wards` (`DiscountReferenceType::slug()`): `GET` (paginated; `filter[search]` code / name / phone, `filter[is_active]`, `filter[kind]`; sorts `code`, `name`), `POST`, `GET|PUT|DELETE {list}/{id}`. Each entry returns `is_used` (named on a bill).
- `CreateDiscountReference`, `UpdateDiscountReference`, `DeleteDiscountReference` (audited `discount_reference.created|updated|deleted`); `DiscountReferenceAttributes` checks the code and kind against the list.
- The admin discount report by reference (grouping bills on `discount_reference_type` / `_id`) is part of Phase 7.

## Next: consumables per exam (built 2026-12-06)

Brief §7, reworked after the lab visit (decided 2026-12-06; full rules and the legacy field mapping in `docs/exam-setup/README.md` §16). It replaces the planned `sh_test_item_consumables` link list, which could not express "one tube per department and tube type".

| Change | Detail |
|---|---|
| `sh_test_items` columns (migration edited in place) | `old_rate`, `vat_rate_bp` (nullable, stored only). Exams: `container_item_id`, `collect_individually`, `needle` (`NeedleRequirement`: `none` / `shared` / `separate`), `collection_count`. Consumables: `consumable_role` (`ConsumableRole`: `container` / `needle` / `child_needle`; a partial unique index allows one active item per needle role). |
| Seeds | `CollectionItemSeeder` (before `TestItemSeeder`): the needle, the butterfly needle and six tubes/containers, under `SERV`, coded by `ExamCode` from their type (`NDL011`, `CNT011`…), never discounted, demo rates. `TestItemSeeder` finds them by name and gives the demo exams a container and needle per department, with exceptions per exam (citrate tests, glucose, 2 Hours ABF, OGTT, ABG, blood culture). |
| Add Vacuette | `POST /api/billing/invoices/collection-items` (`ResolveCollectionItems`, `sh.billing.create`): takes `items` and `patient_id`, or the new patient's `patient_date_of_birth` / `patient_age_years`, and returns the needle and container items (test item shape plus `quantity`). The form puts them on the bill. `CollectionItemsResolver` decides them. Needles: one for all `shared` exams, plus `collection_count` per `separate` exam, plus one per extra draw. Containers: one per department + container type, plus one per extra draw; `collect_individually` exams take `collection_count` of their own. The butterfly needle replaces the needle for a patient under 1 year (`InfantRule`). One entry per item with the total quantity, needle first. `item_kind = consumable` marks the lines. |
| Quote and save | The quote prices the consumable lines sent like any line (never discounted). Save (`CreateInvoice`) refuses a bill whose consumable lines are not exactly the needed ones (`COLLECTION_ITEMS_MISMATCH`, 422); it never adds them. |
| Rules | A missing needle or container item refuses Add Vacuette and save (`COLLECTION_ITEM_MISSING`, 409). Not discountable, rounding only as a last resort, no delivery time or status. They print at the bottom of the Customer Copy only. `test-items/lookup` doesn't return them. Invoice lines are returned in bill order. |
| Tests | `modules/Shared/Tests/Feature/Billing/CollectionItemsTest.php`. |

## Phase 5: Payment methods and online invoices (built)

As built (see the payment task history in git and `task.md` before 2026-12-05):

- `payment_method` (`cash`, `online`) and `payment_status` (`paid`, `due`, `awaiting_payment`, `partially_paid`, `link_expired`) on `sh_billing`, with `gateway_reference` and `gateway_transaction_no`. There is **no** `sh_billing_payments` table yet: a bill keeps one gateway transaction number. Add the table with due collection (Phase 8).
- Online payments go through EPRS (`PaymentGateway` contract → `EprsPaymentGateway`): the link is texted to the patient (`SmsSender`, sms.net.bd), Refresh Invoice asks EPRS, Resend Link reopens it, and `billing:sync-online-payments` records payments every minute.
- Print is refused until an online bill is fully paid (`OnlinePaymentIncomplete`). Only cash bills print with a due.

## Phase 6: Corporate health packages

- Packages, their items, enrolment rosters (by phone), one use per enrolment (`ENROLLMENT_CONSUMED`), company-paid bills (`payer_type = corporate`) **[Q8]**.

## Phase 7: Reports

- Discount consumption by member (employee, lab, special doctor or ward); discount approvals (by approver, type, cashier; approved, changed and rejected); staff referral (marketing); discount by patient type / policy / card / company; package consumption; collections by payment method.
- Rates still to come: Hospital Staff, Corporate (then enable them).

## Phase 8 (proposed, confirm scope): due collection, cancellation, refunds

- Built: Cancel Invoice for an active bill with nothing paid and no module record (`sh.billing.cancel`, reason required, EPRS link closed first).
- Not built: due collection (with `sh_billing_payments`), collect-as-cash on an online bill, cancelling a paid bill, refunds.

## Phase 9: Validation and go-live

- Permissions and role templates; audit coverage; printed copies checked on the A5 pad; discount rates checked against the signed policy; real catalog migration; parallel run with the vendor system.

---

## Phase dependencies

```
Phase 1 (built) ──► Phase 4 (built) ──► Phase 4b (discount update, approval) ──► Discount references dashboard (built)
                         └──► Next: consumables per exam ──► Phase 2 (catalog admin)
        └──► Phase 3 (HN cards, corporate) ──► Phase 6 (packages)
Phase 5 (built) ──► Phase 8 (due collection, payments table)
Phases 1–6 ──► Phase 7 (reports) ──► Phase 9 (go-live)
```

Questions still open per phase: Phase 4 and Phase 4b have none left (answered on 2026-12-05). Phase 3 needs Q5, Q6 and Q7. Phase 6 needs Q8. Phase 8 needs its scope confirmed.
