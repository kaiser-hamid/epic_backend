# Registration & Billing — Implementation Plan

Source: `brief.md` (scope) and `CLAUDE.md` / `README.md` (conventions). **[Qn]** points to an open question in brief §13. Build those parts as configuration data, or keep the rule behind one service method, so an answer changes data or one class rather than the schema.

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

---

## Phase 1: Patient types, discounts, test type hierarchy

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

## Phase 2: Catalog for billing (exam setup, billing scope)

Goal: every item carries what billing needs, and staff maintain the catalog and the discount table through the API.

- `sh_test_items` adds `short_name`, `kind` (`TestItemKind`: `exam`, `consumable`, `urgent_delivery`, `service`), `normal_delivery_hours`, `urgent_delivery_hours` **[Q10]**, `gender`, `urgent_min_lines` / `urgent_max_lines`.
- `sh_test_item_consumables`: `test_item_id`, `consumable_item_id`, `quantity`, `charge_per` (`exam` / `bill`), `is_child`, `is_active` (the legacy Default Service tab).
- Seeds: needle `NDL01` and the tube types; urgent items `D001` (1, 50 tk), `D002` (2, 100 tk), `D010` (3+) **[Q11]**.
- API (`/api/catalog/...`, `sh.test_item.manage`, `sh.department.manage`, `sh.discount_policy.manage`): test items, departments and rooms, and the discount table (edit a policy's rates, activate/deactivate), all audit-logged. `test-items/lookup` also returns `kind`, `discount_group` and delivery hours.
- Tests: an `urgent_delivery` item needs `urgent_min_lines`; a consumable link must point to a consumable; permission refusals.

## Phase 3: HN cards and corporate clients

Goal: the inactive discount rows get their rates per card and per company.

- `sh_hn_cards`: `card_no` (unique), `holder_name`, `phone`, its own rate per discount group, `valid_from`, `valid_until`, `is_active` **[Q6]**. The bill's `hn_card_no` must match an active card in validity (`HN_CARD_INVALID`), and the card's rates price the bill.
- `sh_corporate_clients`: `code`, `name`, rates per group (default 30% pathology, 20% imaging), contract dates, contacts, `is_active`. The bill's `discount_reference_code` must match an active client (`CORPORATE_CLIENT_INVALID`) **[Q7]**. Directors and shareholders, sister concerns and vendors get their tables too, replacing `StaticDiscountReferenceDirectory`.
- Concern Doctors' special rate: per case, with approval **[Q5]**.
- API: lookups for the counter, admin with audit.

## Phase 4: Bill lines (rounding, delivery, urgent, consumables, print)

- **Rounding:** payable = floor to the 10 taka below; the difference goes into line discounts by one replaceable allocation strategy **[Q1]**.
- **Consumables:** per exam, its `exam` consumables; each `bill` consumable once. Clients never send them **[Q12]**.
- **Delivery:** line `delivery_at` from the item's hours; the bill's default is the earliest; a later line shows `(delivery time: 18/10/2026 8:00pm)` **[Q10]**.
- **Urgent delivery:** at most one D item; the urgent line count must fit its range (`URGENT_DELIVERY_MISMATCH`); the quote returns it as a warning **[Q11]**.
- **Print:** Lab heading `Department: Pathology (Sample Collection)`, Non-Lab heading `Department: X-Ray (Room no.: 602)`, delivery suffixes and urgent marks.

## Phase 5: Payment methods and online invoices

- `payment_method` (`cash`, `online`), `payment_status`, and `sh_billing_payments` (append-only, one row per transaction).
- Online: saved unpaid, paid later by invoice no through an `OnlinePaymentGateway` contract; Refresh reads the status; print refused until paid (`INVOICE_NOT_PAID`). Only cash bills may be printed with a due **[Q13]**.

## Phase 6: Corporate health packages

- Packages, their items, enrolment rosters (by phone), one use per enrolment (`ENROLLMENT_CONSUMED`), company-paid bills (`payer_type = corporate`) **[Q8]**.

## Phase 7: Reports

- Discount consumption by discount employee; staff referral (marketing); discount by patient type / policy / card / company; package consumption; collections by payment method.

## Phase 8 (proposed, confirm scope): due collection, cancellation, refunds

## Phase 9: Validation and go-live

- Permissions and role templates; audit coverage; printed copies checked on the A5 pad; discount rates checked against the signed policy; real catalog migration; parallel run with the vendor system.

---

## Phase dependencies

```
Phase 1 (patient types, discounts, test types) ──► Phase 2 (catalog) ──► Phase 4 (lines, rounding, print) ──► Phase 5 (payments)
        └──► Phase 3 (HN cards, corporate) ─────────────────────────────────────────────────────────────► Phase 6 (packages)
Phases 1–6 ──► Phase 7 (reports) ──► Phase 9 (go-live)      Phase 8 only once confirmed
```

Questions still open per phase: Phase 1 ships with defaults for Q2, Q3, Q4, Q9 and Q15. Phase 2 needs Q10 and Q11. Phase 3 needs Q5, Q6 and Q7. Phase 4 needs Q1, Q10, Q11 and Q12. Phase 5 needs Q13. Phase 6 needs Q8.
