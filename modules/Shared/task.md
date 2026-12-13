# Task: Post Order Exam Cancel

Source: `plan.md` §2.5, `brief.md` §3.10, built 2026-12-13. The previous task (Refund Only, done) is in git history (`git show c56d304:modules/Shared/task.md`). **All done 2026-12-13.**

## Rules

| Topic | Rule |
|---|---|
| Form | Billing > Exam Cancel (`/billing/exam-cancel`): scan or type the invoice no and press Enter; the session branch's bill only (`INVOICE_NOT_FOUND`). Tick lines, Cancel Exams, a required reason. |
| Which lines | Any active line: exams, services, needles, tubes, the urgent delivery item. **Decided 2026-12-13:** the Cash In-charge picks needles, tubes and the urgent item by hand; nothing is cancelled automatically (a drawn sample used them). |
| Kept, not deleted | A cancelled line stays on the bill with `status` cancelled, `cancelled_at`, `cancelled_by`, `cancellation_reason`; screens list it struck through. Totals, prints and Blood Bank label codes cover active lines only. |
| Repricing | Each remaining line keeps its own policy discount (`discount_amount` − rounding share); the 10-taka floor is redone over the bill (`InvoiceCalculator::withPolicyDiscounts()`). `sh_billing_discounts.amount` follows. `delivery_at` is kept. |
| Money | The cancel lowers the due first; what was paid past the new payable is refund due (`refundDueAmount()`), paid out by Refund Only. `paid_amount` is unchanged. An online bill's `online_payable_amount` drops with the payable, so the refund never reopens its link. |
| Refused | Cancelled bill (`INVOICE_CANCELLED`); pending discount (`APPROVAL_PENDING`); online bill waiting for its link payment (`ONLINE_PAYMENT_PENDING`); a line of a test type with a test taken (`INVOICE_TEST_TAKEN`, e.g. Blood Bank once its case is open; Pathology/Imaging always allow through the placeholder); only needles, tubes or the urgent item left (`USE_ORDER_CANCEL`); urgent lines not matching the urgent item (`URGENT_DELIVERY_MISMATCH`). A line not on the bill or already cancelled: validation error. |
| Print | None on save (decided 2026-12-13); the updated Customer Copy shows beside the form. |
| History | One `items_cancelled` change row (amounts before/after, the cancelled lines) and one audit entry (`billing.items_cancelled`). |
| Access | `sh.billing.item.cancel` in the bill's branch (Cash in-charge template). |

## Tasks

### A. API

- [x] 1. Migration: line status columns; `paid_amount <= amount` CHECK → `paid_amount >= 0`. `BillingItemStatus`; `BillingItem::isActive()`; `Billing::activeItems()` (totals, test types, discount limits, prints).
- [x] 2. `InvoiceCancellationGate::takenTestTypes()`; `ShowInvoice` marks them; `taken_test_types` on the invoice; line `status` and `cancellation`.
- [x] 3. `CancelInvoiceItemsData`, exceptions `InvoiceDiscountPending`, `OnlinePaymentPending`, `UseOrderCancel`; Action `CancelInvoiceItems`; `InvoiceChangeKind::ItemsCancelled`; `AuditAction::InvoiceItemsCancelled`.
- [x] 4. `SharedPermission::BillingItemCancel`, Cash in-charge template, `BillingPolicy::cancelItems()`, limiter `billing-item-cancel`, route `POST billing/invoices/{billing}/items/cancel`.
- [x] 5. Readers skip cancelled lines: print builder, `InvoiceDirectory::testItemCodes()`, `InvoiceDiscountRepricer`.

### B. Tests

- [x] 6. `CancelInvoiceItemsTest`: paid bill repriced at the lines' own discounts, refund due, history and audit, then Refund Only leaves it paid and the Customer Copy skips the line; a due bill owes nothing back; the guards; urgent item; foreign / cancelled line; permission. Blood Bank: its lines stay once the case is open, other exams go.

### C. Frontend

- [x] 7. `BillingItemStatus`, `InvoiceChangeKind.ItemsCancelled`, `SharedPermission.BillingItemCancel`, line `status` / `cancellation`, `taken_test_types`, error texts; `cancelInvoiceItems` / `useCancelInvoiceItems`; history lines for `items_cancelled`.
- [x] 8. Screen `/billing/exam-cancel`: scan box, summary, blocked state, line list with checkboxes (taken test types locked), Cancel Exams with a reason, change history, Customer Copy on the right 3/8; nav entry.
- [x] 9. Cancelled lines struck through with a badge on the bill page and Order Cancel; Order Update skips them.

### D. Wrap-up

- [x] 10. Migration run, `permissions:sync`; backend tests, PHPStan (changed code clean), Pint; frontend typecheck, lint, tests, build.
- [x] 11. `plan.md` §2.5 and status, Blood Bank `workflow.md`.
