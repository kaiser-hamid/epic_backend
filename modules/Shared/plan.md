# Billing Supporting Features — Implementation Plan

Source: `brief.md` (scope, 2026-12-12), the legacy screenshots in `docs/billing/`, and `CLAUDE.md` / `README.md` (conventions). This plan replaces the Registration & Billing plan, which is built; it is in git history (`git show b60ec07:modules/Shared/plan.md`). **[§n]** points to a section of `brief.md`.

## Status (2026-12-13)

| Phase | Status |
|---|---|
| 1. Structural analysis | **Done** (this plan) |
| 2.0 Foundation | The part Order Update needs is built (proxy name, change log, lookup); the rest comes with its features |
| 2.1 Order Update | **Done** 2026-12-12 |
| 2.2 Due Collection (cash) | **Done** 2026-12-12 |
| 2.4 Order Cancel | **Done** 2026-12-13 |
| 2.6 Refund Only | **Done** 2026-12-13 |
| 2.5 Post Order Exam Cancel | **Done** 2026-12-13 |
| 2.7 Post Order Exam Add | **Done** 2026-12-13 (`task.md`) |
| 2.3 Post Order Discount | **Done** 2026-12-14 (`task.md`) |
| 2.8 Referral Change | **Done** 2026-12-14 (`task.md`) |
| 2.9 Patient Demography | **Done** 2026-12-14 (`task.md`) |
| 3. Money Receipt via the invoice list | Done 2026-12-14 |
| 4. Reports | Outlined; columns wait for the legacy report screenshots |
| 5. B2B (Due Collection B2B, Corporate Due Collection, Discount Only B2B) | Deferred until discussed |

## Decisions taken (2026-12-12)

| Topic | Decision |
|---|---|
| Legacy menus | Not copied. Each form searches an invoice (or a patient) and acts on it; reports are listings [§2.1]. |
| Proxy exam name | Kept per bill line (`sh_billing_items.proxy_name`); the exam master never changes. **Never printed** on bill copies for now (the patient has already left the counter). Shown on software screens and in reports: billing screens now, and the Sample Collection, Lab, Radiology and Report modules when they are built. Not sent to EPRS (it refuses a changed invoice). |
| Order Update fields | Remarks, the marketing staff reference, proxy names. Delivery time, patient details and referral doctors are not on this form (patient details: Patient Demography; doctors: Referral Change). |
| Exam add approval | Every bill may take an exam add, whatever its discount state (approved, pending, or an earlier add still pending). The exams go on the bill at once. **Revised 2026-12-14:** on a bill whose policy needs no approval they take the bill's discount, final; on one that needs approval they take General Patient's (`GENERAL`) rates as they are now, and that discount waits for the Cash In-charge (approve as is / changed / reject: what isn't approved becomes due). A bill without a policy takes General's rates, final. Each pending discount is decided on its own lines only, on its own Exam Add approvals list (kept apart from Discount approvals, 2026-12-14). |
| Discount policy on every bill | **Decided 2026-12-14:** the bill form opens on General Patient with General discount selected, and the discount is required. A General bill saved without one takes `GENERAL`; other types that offer an active policy must pick one (`discount_policy_id` validation error); a type offering none (Corporate today) is billed without a discount. |
| Printing after a change | A due collection, refund or discount change prints the **updated Customer Copy as an original** (no "Duplicate", no reason), same invoice no. An exam add also prints the Lab / Non-Lab copies of **the new lines only**. |
| Needles and tubes on exam add | Worked out from the new exams only; the bill's earlier needles and tubes are ignored (those samples are taken). |
| Roles | Cash Executive = `Cashier` template, Cash In-charge = `Cash in-charge` template. Each action has its own permission; templates only bundle them. |

---

## Phase 1: findings that shape the design (as built)

- **Exam names are read live.** Bill lines store no name or code. `InvoiceItemResource` (L43-45), `InvoicePrintBuilder` (L189, L200, all copies) and `OnlinePaymentRequestBuilder` (L46-49) read `testItem->name`. EPRS hashes the registered payload and refuses a changed re-send (`INVOICE_CONFLICT`). Blood Bank reads only codes (`InvoiceDirectory::testItemCodes()` → sample label `V02`); `bb_billable_items.test_item_name` is a copy nothing reads. Sample Collection, Lab, Radiology and Report modules don't exist yet.
- **No payment ledger.** Only `sh_billing.paid_amount`; the print shows one "Initial Collection" row. Only `RecordGatewayPayment` raises `paid_amount` after save.
- **CHECKs block lowering the payable.** `paid_amount <= amount` and `online_payable_amount <= amount` (migration `2026_11_09_000005` L36-37).
- **Lines can't be cancelled or re-added.** `sh_billing_items` has `unique(billing_id, test_item_id)`, no status, no soft delete.
- **Pricing.** `InvoicePricer` prices unsaved bills only (today's catalog, `now()`). `InvoiceCalculator::withPolicyDiscounts()` is pure and can reprice saved lines. `InvoiceDiscountRepricer::decide()` (L46-106) is the model for repricing an issued bill under row locks. Lines don't keep the item's own discount rate, only `discount_not_allowed`.
- **Online helpers compare amounts.** `awaitsOnlinePayment()` and `isPrintable()` compare `paid_amount` with the link amount, so a refund would wrongly reopen the link. `dueAmount()` isn't clamped at 0.
- **Cancel.** `CancelInvoice` refuses any paid bill (`InvoiceHasPayment`) and a bill with an `opens_record` line; it closes the EPRS link first under `billing:{id}:gateway`. No role template grants `sh.billing.cancel`.
- **No lookup by invoice no** except `?filter[invoice_no]=` on the list; `InvoiceDirectory::findByInvoiceNo()` has no endpoint.
- **Patients.** No update endpoint, permission or policy. Bills and Blood Bank cases store only `patient_master_id` (no snapshot), so every print shows the current details. `RegisterPatient::age()` always stores a date of birth.
- **History.** Audit logs can't be listed per bill. Precedents: `bb_unit_movements` (append-only rows), `bb_test_results` (versions).
- **Frontend.** `InvoiceScanBox` lives in `modules/blood-bank` and the lint boundary keeps billing from importing it. Reusable: `DataTable`, `useListParams`, `ScanFilter`, `ReasonDialog`, `AutocompleteInput`, `StaffCombobox`, `AddDoctorDialog`, `useTestItemLookup`, the form controls, `<Money>`. No export and no patient page exist.
- **Side findings, not fixed here.** There is no `tests/Arch` folder, although `CLAUDE.md` says the boundary rules are enforced by arch tests. `SharedTransactionalData::tables()` misses `sh_billing_documents`. Deciding a discount on an online bill whose link was sent already breaks Resend Link (`INVOICE_CONFLICT`).

## Ground rules for every post-order change

- One Action per change. It owns a `DB::transaction` and locks the bill and its lines (`lockForUpdate`); a change that may touch the payment link also runs under `RecordLock` `billing:{id}:gateway`. Money writes take an `idempotency_key` (`IdempotencyGuard`). Each endpoint has a named rate limiter.
- Totals are recomputed server-side through `InvoiceCalculator`; the payable is floored to 10 taka over the bill's active lines.
- Each change writes one `sh_billing_changes` row (the bill's history, and the source of the reports) and one audit log entry with old and new values.
- A cancelled bill takes no change except a refund.
- Exam Cancel is refused while any discount on the bill is pending (`APPROVAL_PENDING`): the Cash In-charge decides it first. Post Order Discount is refused while the bill's own policy discount is pending, and closes its pending Exam Add discounts as approved. Exam Add is allowed whatever the discount state.
- Post Order Discount, Exam Add and Exam Cancel are refused while an online bill still waits for its link payment (`ONLINE_PAYMENT_PENDING`), because EPRS refuses a changed invoice. Due Collection on such a bill closes the link first.
- Migrations are edited in place on the dev DB and checked with `php artisan migrate:fresh --seed` (dev only). New tables go into `SharedTransactionalData::tables()`.
- Tests cover business rules only: Actions, services, policies, domain errors and API contracts, one focused test per rule.

---

## Phase 2.0: Foundation

Built piece by piece with the first feature that needs it.

| Piece | Design | Built with |
|---|---|---|
| `sh_billing_items.proxy_name` | string(255), nullable. `BillingItem::displayName()` = proxy ?? catalog name. | 2.1 Order Update |
| `sh_billing_changes` | Append-only change log per bill: `billing_id`, `branch_id`, `kind` (`InvoiceChangeKind`: `order_updated`, `referral_changed`, `discount_changed`, `items_added`, `items_cancelled`, `order_cancelled`), `reason`, `details` jsonb (old/new values, line ids), `created_by`. Money kinds add `subtotal_before/after`, `discount_before/after`, `amount_before/after`; exam add adds `approval_status` (`DiscountApprovalStatus`), `requested_discount_amount`, `approved_discount_amount`, `decided_by`, `decided_at`, `decision_remark`. Columns are added in place as each kind is built. | 2.1 (base columns) |
| Invoice lookup | `GET billing/invoices/find?invoice_no=`: the session branch's bill, else `INVOICE_NOT_FOUND` (404). Returns the invoice resource with its `changes`; later also payments, due, refund due. | 2.1 |
| `sh_billing_payments` | `billing_id`, `branch_id`, `kind` (`BillingPaymentKind`: `initial`, `due_collection`, `refund`), `method` (`PaymentMethod`), `amount` (> 0), `gateway_transaction_no`, `remarks`, `billing_change_id`, `received_by`, `received_at`, `idempotency_key` (unique). `sh_billing.paid_amount` = Σ payments − Σ refunds, kept in the same transaction. `CreateInvoice` writes the initial cash row; `RecordGatewayPayment` writes each online delta. | 2.2 Due Collection |
| `sh_billing` money rules | Drop both CHECKs; add `paid_amount >= 0`. Bill totals cover active lines only. `Billing` helpers: `payableAmount()` (0 when cancelled), `dueAmount()` clamped at 0, `refundDueAmount()`, `awaitsOnlinePayment()` from the link statuses (AwaitingPayment, PartiallyPaid, LinkExpired), `isPrintable()` through it. | 2.2 / 2.4 |
| Line status | `sh_billing_items.status` (`BillingItemStatus`: active / cancelled), `cancelled_at`, `cancelled_by`, `cancellation_reason` (built with 2.5); `added_in_change_id` (built with 2.7). The unique on (`billing_id`, `test_item_id`) is a partial unique index for active, non-consumable lines (2.7), so a cancelled exam can be added again. | 2.5 / 2.7 |
| `IssuedInvoiceRepricer` | Reprices a locked bill's active lines from per-line policy shares through `InvoiceCalculator::withPolicyDiscounts()`, redoing the floor over the whole bill. `InvoiceDiscountRepricer` reuses it and shares a bill-discount decision over the **original active lines only** (`added_in_change_id` null); an exam-add decision touches only that change's lines. Lines a step does not reprice are kept exactly as they are (`BillAmounts`); the repriced lines take the cut that floors the whole bill down to 10 taka, so a rounding the bill already gave is never taken back. | 2.3 |
| Print | `BillingPrintDocumentType` adds `PaymentCopy` (printable = the payment row) and `ChangeCopy` (printable = the change row), so each first print is an original. The builder skips cancelled lines, can limit the department copies to one change's lines, prints catalog names, and lists every payment and refund from the ledger. | 2.2 |
| `InvoiceDirectory::lines()` | Each line's display name, catalog name, code, status, test type and delivery, for the modules that show exams (Sample Collection, Lab, Radiology, Reports). **The rule:** those modules read exam names only through it, never from `sh_test_items`. Added with its first consumer; `testItemCodes()` then skips cancelled lines. | first consumer |
| Permissions | `sh.billing.update` (2.1), `.due.collect`, `.discount.change`, `.item.cancel`, `.refund`, `.item.add`, `.item.add.approve`, `.referral.change`, `sh.patient.update`. Cashier: due collect, refund, item add, referral change. Cash in-charge: update, cancel, item cancel, discount change, item add approve, patient update. | per feature |
| Frontend | The scan box moves to `components/scan-lookup-box.tsx` (Blood Bank keeps a wrapper). Shared post-order pieces in `modules/shared/billing`: invoice summary, financial status, line list, history. One page per form under `app/(app)/billing/`. | 2.1 |

---

## Phase 2: Core transactional features

### 2.1 Order Update [§3.1] (done 2026-12-12, `task.md`)

- `GET billing/invoices/find?invoice_no=` loads the bill. `PATCH billing/invoices/{id}` (`sh.billing.update`, `throttle:billing-update`) takes `remarks`, `referred_by_staff_id`, `items[{id, proxy_name}]` and an optional `reason`.
- A proxy name is trimmed; blank or equal to the catalog name clears it. Only changed values are saved; a save with no change writes nothing. A cancelled bill is refused (`INVOICE_CANCELLED`, 409); a line of another bill is a validation error.
- The API returns each line's display name as `name`, plus `catalog_name` and `proxy_name`. The bill print and the EPRS request keep the catalog name.
- Tests: lookup (found; another branch or unknown → 404); save and history; clearing; cancelled; foreign line; permission; no-op; the print shows the catalog name.

### 2.2 Due Collection (Regular) [§3.2]

- `POST billing/invoices/{id}/payments` (`sh.billing.due.collect`): `amount`, `method` (cash only for now), `remarks`, `idempotency_key`. The amount is 1..due (`PAYMENT_EXCEEDS_DUE`); a cancelled or paid bill is refused.
- **Decided 2026-12-12: cash only, the online link is ignored.** Due Collection never calls EPRS, also on an online bill still waiting for its link; the cash goes on the bill like any other payment, up to the whole due. **Open item:** the link stays open at EPRS, so the patient could still pay it; once the bill is paid up to its link amount `RecordGatewayPayment` stops recording (the bill no longer awaits), so such a payment would not show in LIS. To settle when online methods and link closing are discussed.
- Writes a `due_collection` payment row and updates `paid_amount` and `payment_status`; audited (`billing.due_collected`). Given / Change are a screen calculator only.
- Print: `POST billing/invoices/{id}/payments/{payment}/print` prints the updated **Customer Copy only** as the payment's receipt (`PaymentCopy`, logged per payment): the first print is an original, a reprint needs a reason. The Customer Copy lists every collection from the ledger.
- Built 2026-12-12: the ledger (`sh_billing_payments`, `BillingPaymentKind` initial / due_collection; `CreateInvoice` and `RecordGatewayPayment` write their rows), `CollectInvoiceDue`, `PrintInvoicePayment`, `sh.billing.due.collect` (Cashier and Cash in-charge templates), the `/billing/due-collection` screen. The bill CHECKs (`paid_amount <= amount`) stay until a change can lower the payable.
- The payment method stays an enum on each payment row, so online methods can be added later. **Online methods are discussed before they are built.** Patients paying a due online from home (EPRS minute sync) is planned.
- Tests: the ledger sums to `paid_amount`; limits; an online bill takes cash with no gateway call; the print is an original, then a duplicate.

### 2.3 Post Order Discount [§3.3] (done 2026-12-14)

- **Revised 2026-12-14:** an **extra discount on top of the policy**, not a new total. `PUT billing/invoices/{id}/discount` (`sh.billing.discount.change`, Cash in-charge), with no approval step: an amount or a % of the bill (exam and service lines not `discount_not_allowed`), and a required reason. It replaces the earlier extra discount; 0 removes it. The policy and each line's policy discount stay. `POST …/discount/quote` prices it without saving.
- `InvoiceExtraDiscountPricer`: shared over the base lines by line amount (`ProportionalDiscountAllocator`, capped at each line's payable), each line keeping its policy discount and earlier rounding, then the 10-taka floor; stored per line in `sh_billing_items.extra_discount_amount`. `sh_billing_discounts.amount` stays the policy's part.
- Given only while the bill has a due (decided 2026-12-14): on a bill with nothing due the extra discount can't change (`INVOICE_HAS_NO_DUE`, 409); a save that keeps it as it is still closes pending Exam Adds. A new extra discount is at most the due: the payable never drops below what is paid (`DISCOUNT_EXCEEDS_DUE` with `max_amount`), so it never creates a refund. Refused while the bill's own discount is pending (`APPROVAL_PENDING`), on a cancelled bill, and on an online bill awaiting its link payment. It closes the bill's pending Exam Add discounts as approved (Exam Add approvals' Make Discount opens this screen).
- Change row `discount_changed` with the amounts and extra discount before and after. Save & Print prints the Customer Copy as a `ChangeCopy` original.
- Every invoice-search screen keeps `?invoice_no=` in the URL (reload and direct links).

### 2.4 Order Cancel [§3.5] (done 2026-12-13)

- `CancelInvoice` is extended to paid bills: the cancel is recorded and everything paid becomes refund due. `InvoiceHasPayment` goes; a payment EPRS reports while the link is being closed is recorded, and the cancel goes on.
- Refused once a test on the bill was taken (`INVOICE_TEST_TAKEN`), asked per test type through `InvoiceCancellationCheck`: Blood Bank once a case was opened; Pathology and Imaging through `NoTestTakenPlaceholder` (always allows) until their case opening is built. `sh.billing.cancel` joins the Cash in-charge template.
- Change row `order_cancelled`. The Order Cancel page is a scan box plus the existing cancel dialog.
- Tests: a paid bill cancels with refund due = paid; a record-opening bill is refused.
- Built 2026-12-13: `Billing::refundDueAmount()` (all that was paid on a cancelled bill, else the overpayment) and `refund_due_amount` on the invoice; `dueAmount()` clamped at 0 and 0 once cancelled. The cancel answers with the bill's history and payments. `InvoiceHasPayment` is removed. The `/billing/order-cancel` screen (scan box, summary with the refund due, exams, cancel with reason, history); the change history moved to `invoices/components/invoice-change-history.tsx`. The ledger is left as it is: Refund Only (2.6) writes the refund rows.

### 2.5 Post Order Exam Cancel [§3.10] (done 2026-12-13, `task.md`)

- `POST billing/invoices/{id}/items/cancel` (`sh.billing.item.cancel`) with `item_ids` and a required `reason`. Lines are marked cancelled (who, when, why), never deleted.
- Refused: a line that opened a record; cancelling every exam (`USE_ORDER_CANCEL`); an urgent-delivery mismatch in what remains (cancel the urgent delivery item too); a pending discount (`APPROVAL_PENDING`); an online bill waiting for its link payment.
- The remaining lines keep their policy shares and are repriced. Any overpayment becomes refund due.
- Change row `items_cancelled` with the lines and amounts.
- Tests: the guards; repricing; refund due.
- Built 2026-12-13: line status on `sh_billing_items`; `sh_billing` CHECK `paid_amount <= amount` became `paid_amount >= 0` (`online_payable_amount` drops with the payable instead). `CancelInvoiceItems` (gateway lock, row locks; each remaining line keeps its policy discount, the 10-taka floor redone; `sh_billing_discounts.amount` follows), `sh.billing.item.cancel` (Cash in-charge template), `taken_test_types` on the single bill (`InvoiceCancellationGate::takenTestTypes()`, asked per test type of the chosen lines), cancelled lines skipped by the prints, the Blood Bank label codes and discount decisions. **Decided:** the Cash In-charge picks needles, tubes and the urgent delivery item by hand (nothing is cancelled automatically); no print on save. `USE_ORDER_CANCEL` once only needles, tubes or the urgent item would be left. The bill's `delivery_at` is kept. Screen `/billing/exam-cancel`; cancelled lines show struck through on the bill page and Order Cancel.

### 2.6 Refund Only [§3.4] (done 2026-12-13, `task.md`)

- `GET billing/refunds` (refund-due bills in the branch, with a Refunded tab). `POST billing/invoices/{id}/refunds` (`sh.billing.refund`): `amount` = the whole refund due (`REFUND_AMOUNT_MISMATCH`, `NOTHING_TO_REFUND`), an optional reason, `idempotency_key`; cash at the counter.
- Writes a `refund` payment row and lowers `paid_amount`. Prints a `PaymentCopy` original. It never cancels anything itself.
- Tests: limits; refund due after an order cancel and after an exam cancel; a second refund up to what's left.
- Built 2026-12-13: `BillingPaymentKind::Refund`, `RefundInvoice` (idempotency, row lock, audit `billing.refunded`; the reason is the refund row's remarks), `ListRefunds` (`filter[status]` `due` / `refunded`), `sh.billing.refund`, `sh.billing.refund.due.view` and `sh.billing.refund.done.view` (the Refunded list's two tabs, its own menu; both in the Cashier and Cash in-charge templates), `refunded_amount` on the invoice. The receipt is the Customer Copy through the existing `PaymentCopy` print, stamped CANCELLED on a cancelled bill, with the refunded and refund due totals and the refund rows negative in the ledger list. The screens `/billing/refund-only` (the refund form) and `/billing/refunds` (Refunded list). The exam-cancel test waits for 2.5 (no active bill can be overpaid yet). **Open item:** online-paid money is refunded in cash at the counter too; refunding back through EPRS is not discussed.

### 2.7 Post Order Exam Add [§3.6]

- `POST billing/invoices/{id}/items/quote`, `POST .../items/collection-items` (the needles and tubes for the **new exams only**) and `POST .../items` (`sh.billing.item.add`) with `items`, a required reason (the legacy "Reentry Reason"), an optional cash `paid_amount` and `idempotency_key`.
- New lines are priced at today's rate with the bill's snapshotted group rates (or its custom percent) and the item's own override, timed from now. Rules: the urgent rule over the whole bill; no record-opening items; the consumables sent must be exactly those the new exams need (`COLLECTION_ITEMS_MISMATCH`). The bill's lines are kept exactly as they are; the new lines take the cut that floors the whole bill down to 10 taka (a bill billed at 570 tk for 576, plus an exam of 125.10 tk, comes to 690 tk, not 700).
- Allowed whatever the bill's discount state. A policy needing no approval: the bill's rates, applied. A policy needing approval: General Patient's rates, pending on the change row (`details.discount_name` names the policy used). Listed on `GET billing/item-addition-approvals` (Discount approvals lists bill discounts only); `POST billing/invoice-changes/{id}/approve` (as is, or a changed amount or percent, at most the due) and `.../reject` (remark) reprice that change's lines only (`sh.billing.item.add.approve`). Several pending adds on one bill are decided one by one, and independently of the bill's own pending discount.
- A typed paid amount becomes a `due_collection` payment linked to the change. Prints a `ChangeCopy` original: the Customer Copy plus the Lab / Non-Lab copies of the new lines only.
- Tests: pricing at the bill's rates, or General's when the bill's policy needs approval; needles and tubes for the new exams only; General → applied; other → pending, then approve / changed / reject; an add on a bill whose discount is pending leaves each decision to its own lines; paid amount; print copies.
- Built 2026-12-13 (`task.md`). Differences from the design above: the reason is **optional**; whether the new lines' discount waits is decided by the bill's policy (pending when it needs approval, so General is applied); a custom discount typed as an amount gives the new lines the share it was of the bill's own tests; the approvals are `POST billing/invoices/{id}/changes/{change}/approve` and `/reject`; the screen is laid out like Order Update with an "Amt after discount" column and the bill's lines on the right; payment is cash only (Online shown disabled). Exam Cancel also waits for a pending add's discount. The partial unique index and `sh_billing_payments.billing_change_id` came with it.

### 2.8 Post Order Referral Change [§3.11] (done 2026-12-14)

- `PUT billing/invoices/{id}/referral` (`sh.billing.referral.change`, Cashier and Cash in-charge templates): `doctor_id`, `second_doctor_id`, `is_self_referral`, and a required `reason` (the legacy "Change Reason"). Same rules as the bill form, with Add Doctor (`DoctorPolicy::create` also allows the permission). A doctor newly put on the bill must be active; the bill's own may stay after being deactivated.
- The staff reference and the referral remark aren't on this form. A save that changes nothing writes nothing; otherwise one change row `referral_changed` (doctors' code and name before and after) and one audit entry. No price change, so no print and no online-payment or pending-discount refusal; only a cancelled bill is refused. Blood Bank reads the doctor live through `InvoiceSummary`.

### 2.9 Patient Demography Modification [§3.13] (done 2026-12-14)

- **Revised 2026-12-14:** a patient **list** (`/billing/patient-demography`) instead of a single lookup: `GET patients` with `filter[patient_no]` (exact, focused on load) and `filter[search]` (name, phone, address; also patient no and national id), each applied on Enter or blur. Each row's three-dot menu has Edit.
- `PUT patients/{id}` (`sh.patient.update`, Cash in-charge template with `sh.patient.view`): the whole record with `RegisterPatientData`'s rules; the patient no is read-only and never saved. Gender is editable. The age ↔ date of birth logic moved from `RegisterPatient::age()` to the shared `PatientAge` service used by both.
- Audit `patient.updated` with the old and new values of the changed fields only; a save that changes nothing writes none. No bill snapshot exists, so reprints of earlier bills show the corrected details.

---

## Phase 3: Money Receipt [§3.12]

No new page: the invoice list becomes **Billing > Reports > Money Receipt** (still `/billing/invoices`). It searches by invoice no, shows the payable, the due and the status, and has "Print duplicate" (logged by `PrintLogger`, reason required).

- Copy selection (the legacy "Print Foil / Department Requisition Slip"): `GET billing/invoices/{id}/copies` lists the bill's copies in print order, each with a key (`customer`, `lab`, `department:{id}`) and its tests. `POST …/print` and `GET …/preview` take `copies[]` to print or show only those; a key the bill doesn't have is a validation error. Leaving `copies` out prints every copy, as before. "Select copies" (row menu and bill page) opens it, with Select all, Show and Print.
- The bill page (`GET billing/invoices/{id}`, now with its history) shows the payment history with a Reprint of each payment's `PaymentCopy`, and the change history with a Reprint of each Exam Add's and Post Order Discount's `ChangeCopy`, under the same permissions as the endpoints.
- List filters: status, billed from / to, and a balance filter (`filter[has_due]`, `filter[has_refund_due]`), all kept in the URL.

## Phase 4: Reports [§4]

Listings in the Billing module with filters, pagination and a new CSV export (audit-logged). Permissions `sh.billing.report.view` and `sh.billing.report.export`. Every report covers the session branch.

| Report | Source |
|---|---|
| Cancel Invoice | `order_cancelled` / `items_cancelled` changes and the cancelled lines |
| Outstanding | active bills with a due |
| Collection | `sh_billing_payments` by date, method and user |
| Due | dues made at billing and dues collected, per period |
| Discount | the policy discount, post-order `discount_changed` rows, approvals |
| Refund | refund rows and the refund due |
| Others | [confirm] |

Exam names in reports are display names. The columns and filters wait for the legacy report screenshots.

## Phase 5: B2B (deferred) [§3.7–3.9]

Due Collection (B2B), Corporate Due Collection and Discount Only (B2B) settle several invoices of one party at once (the screenshots list a B2B party's or corporate's invoices in a date range, with a discount per invoice). They relate to `sh_labs`, `sh_corporates` and the payments ledger. Not built until discussed.

---

## Phase dependencies

```
2.1 Order Update (change log, lookup, proxy name)
  └─► 2.2 Due Collection (payments ledger, print copies) ──► 2.6 Refund Only
  └─► 2.3 Post Order Discount (IssuedInvoiceRepricer)
  └─► 2.4 Order Cancel ──► 2.6 Refund Only
  └─► 2.5 Exam Cancel (line status) ──► 2.6 Refund Only
  └─► 2.7 Exam Add (needs 2.2, 2.3 repricer, 2.5 line columns)
  └─► 2.8 Referral Change
2.9 Patient Demography (independent)
2.2 ──► 3 Money Receipt ──► 4 Reports ──► 5 B2B (after discussion)
```

Open items: Order Update delivery time; online refunds (cash at the counter for now); report columns and "Others"; B2B requirements.
