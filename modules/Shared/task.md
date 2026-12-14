# Task: Post Order Exam Add

Source: `plan.md` §2.7, `brief.md` §3.6, built 2026-12-13. The previous task (Post Order Exam Cancel, done) is in git history (`git show 1a9e6f1:modules/Shared/task.md`). **All done 2026-12-13.**

## Rules

| Topic | Rule |
|---|---|
| Form | Billing > Exam Add (`/billing/exam-add`), laid out like Order Update: scan or type the invoice no and press Enter (session branch only, `INVOICE_NOT_FOUND`); the invoice summary on top; the test lines as on the bill form, with an "Amt after discount" column and Add Vacuette; the bill's lines on the right, refreshed after each add; then payment, an optional reason and Save. |
| Pricing | New lines at today's catalog rate, timed from now. They take the bill's discount: a group-rate policy's snapshotted rates (or the item's own rate); a custom discount's typed %, else the share the typed amount was of the bill's own tests and services. No discount on the bill: full price. Needles, tubes and the urgent item are never discounted. Existing lines are kept exactly as they are; the new lines take the cut that floors the whole bill down to 10 taka, so the rounding the bill already gave is never taken back (570 tk + an exam of 125 tk = 690 tk, not 700). The discount decision on an add, and on the bill's own discount, reprice only their own lines the same way. |
| Vacuette | Add Vacuette gives the needles and tubes of the **new exams only** (the needle by the bill's patient's age); saving checks them (`COLLECTION_ITEMS_MISMATCH`). |
| Approval | **Decided 2026-12-13:** the bill's policy decides. A policy that needs no approval (General): the cashier's add is final. A policy that needs approval: **(revised 2026-12-14)** the new lines take General Patient's rates, and that discount is pending on the change row (`approval_status`, `requested_discount_amount`); the totals already include it. The cash in-charge decides it on Exam Add approvals (`/billing/exam-add-approvals`), kept apart from Discount approvals: as requested, another amount or %, or reject (remark). **For now (2026-12-14)** the page lists the adds under Pending / Approved / Rejected tabs with a placeholder "Make Discount" link instead of Approve / Reject; the approve and reject endpoints stay. Only that add's lines are repriced; several adds and the bill's own pending discount are decided independently. |
| Payment | Cash only (Online shown, disabled). Paid follows the new due; at most the due (`PAYMENT_EXCEEDS_DUE`); what isn't paid stays due unless the patient type allows none (`DUE_NOT_ALLOWED`). The cash is a `due_collection` payment with `billing_change_id`. |
| Refused | Cancelled bill (`INVOICE_CANCELLED`); online bill waiting for its link payment (`ONLINE_PAYMENT_PENDING`); urgent lines not matching the urgent item, over the whole bill (`URGENT_DELIVERY_MISMATCH`). Validation: a test or service already active on the bill, listed twice, or a record-opening item (Blood Bank). A cancelled exam can be added again. |
| Exam Cancel | Now also waits while an add's discount is pending (`APPROVAL_PENDING`). |
| Print | Save prints the updated Customer Copy plus the Lab / Non-Lab Copies of the new lines only (`ChangeCopy`, logged per change; a reprint needs a reason). Whoever may add exams may print it. |
| History | One `items_added` change row (amounts before/after, the added lines, the cash taken, the approval) and audit entries (`billing.items_added`, `billing.item_addition_approved` / `_rejected`). Resubmitting the idempotency key adds nothing. |
| Access | `sh.billing.item.add` (Cashier and Cash in-charge templates); `sh.billing.item.add.approve` (Cash in-charge). |

## Tasks

### A. API

- [x] 1. Migration: `sh_billing_items.added_in_change_id`; the unique (`billing_id`, `test_item_id`) becomes a partial index over active non-consumable lines; approval columns on `sh_billing_changes`; `sh_billing_payments.billing_change_id`.
- [x] 2. `InvoiceItemAdditionPricer` (+ `PricedItemAddition`), `QuoteInvoiceItemAddition`, `ResolveAddedCollectionItems`, `AddInvoiceItems`; `InvoiceChangeKind::ItemsAdded`.
- [x] 3. `ItemAdditionDiscountDecider`, `ApproveItemAddition`, `RejectItemAddition`, `ListItemAdditionApprovals`; `Billing::additionDiscountLimits()`; the bill's own discount decision (`InvoiceDiscountRepricer`) leaves added lines alone.
- [x] 4. `PrintInvoiceChange` (`BillingPrintDocumentType::ChangeCopy`, morph `sh.billing_change`); the print builder's copies can be limited to one add's lines.
- [x] 5. Permissions, templates, `BillingPolicy::addItems()` / `printChange()` / `decideItemAddition()`, limiter `billing-item-add`, routes.

### B. Tests

- [x] 6. `AddInvoiceItemsTest`: add with vacuette at the bill's rates, part paid, idempotent, prints new lines only; pending adds approved (changed amount) and rejected independently, Exam Cancel waits; the bill's own decision keeps an add's discount; re-add a cancelled exam, refusals (already on the bill, Blood Bank item, vacuette); paid past the due, no due allowed, cancelled bill; permissions.

### C. Screens

- [x] 7. `/billing/exam-add`, `/billing/exam-add-approvals`; the bill form's lines table and payment fields reused (`TestLinesFields`, `PaymentFields`); the approve dialog shared (`DiscountApproveDialog`); history shows Exams added.
