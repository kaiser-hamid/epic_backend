# Task: Health Package

Source: `healthpackage.md`, decisions agreed 2026-12-15. The previous task (Money Receipt, done) is in git history (`git show 4f30fb5:modules/Shared/task.md`).

## Rules

| Topic | Rule |
|---|---|
| Package | Marketing > Health Packages (`sh.health_package.view` / `.manage`), one list for every branch: name (unique, case ignored), exams (exam items only, once each), the needles and tubes they need, a fixed price (whole taka), delivery hours, active. Deactivated, never deleted. |
| Gender | Each package is for Male, Female or Both (`gender`). A package bill offers only the packages for the patient's gender. |
| Vacuettes | Added when the package is made, by the Add Vacuette button (adult needle); picking an exam does not add them. Save first checks that the exams have not changed since Add Vacuette (else a dialog offers it and nothing is sent); saving an active package refuses needles and tubes that differ (`COLLECTION_ITEMS_MISMATCH`, same dialog). A package bill uses the stored ones as they are, infants included. |
| Price | Only the price is fixed. Rates are the catalog's at any moment: total = exams + vacuettes today, discount = total − price. An active package must cost at most its total and hold only active items; an inactive one skips those checks (so it can always be deactivated), and they run again on activation. `is_billable` = active, items active, price not above total. |
| Package bill | Lines fixed by the package: no adding or removing exams or vacuettes. Payable = the package price exactly (no 10 tk rounding). The discount sits on the exam lines only, shared in proportion to their price; needles and tubes keep their full rate; Discount Not Allowed is ignored. |
| Bill fields | Internal patient type Health Package (never shown or picked). Default doctor from config, editable. Marketing staff = existing staff reference, optional. Prescription photo optional. Delivery time from the package's hours, editable; no urgent. Due allowed. |
| After save | Exam Cancel, Post Exam Add and Post Order Discount refuse a package bill; Order Cancel, Order Update, Referral Change, Due Collection, Refund and Patient Demography work as usual. |
| Display | The package name on the bill page and the Customer Copy. |

## Tasks

- [x] 1. Marketing: `sh_health_packages`, `sh_health_package_items`; `HealthPackageComposition`, `HealthPackageTotals`; `CreateHealthPackage`, `UpdateHealthPackage`; list, show, quote and collection-items under `/api/billing/health-packages`; lookup `?kind=`; permissions; `HealthPackageTest`.
- [x] 2. Frontend Marketing > Health Packages: list (flags active packages not billable), full-page add / edit form with gender, exam search, Add Vacuette with a save-time vacuette check, and live totals.
- [x] 3. Package bill: `PatientType::HealthPackage` (hidden), shared save steps moved out of `CreateInvoice`, `CreateHealthPackageInvoice`, `sh_billing.health_package_id` / `health_package_name`, default doctor config, lookup of billable packages.
- [x] 4. Lock package bills against Exam Cancel, Post Exam Add, Post Order Discount (`HEALTH_PACKAGE_BILL_LOCKED`).
- [x] 5. Package name on the bill page and Customer Copy.
- [x] 6. Frontend: New Invoice Entry / New Health Package Entry toggle (fixed width), Health Package Entry form.
