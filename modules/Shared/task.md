# Task: Refund Only

Source: `plan.md` §2.6, `brief.md` §3.4, built 2026-12-13. The previous task (Order Cancel, done) is in git history (`git show ac23674:modules/Shared/task.md`). **All done 2026-12-13.**

## Rules

| Topic | Rule |
|---|---|
| Form | Billing > Refund Only (`/billing/refund-only`): scan or type the invoice no and press Enter (focused on load), or come from the Refunded list (`?invoice_no=`); the session branch's bill only (`INVOICE_NOT_FOUND`). |
| What is refundable | `Billing::refundDueAmount()`: everything paid on a cancelled bill (Order Cancel), less what was refunded; on an active bill, what was paid past the payable (an exam cancel, not built yet). Refund Only never cancels anything itself. |
| Amount | Cash only, always the whole refund due: shown on screen, not editable. The API takes the amount the screen showed (paisa) and refuses anything but the current refund due (`REFUND_AMOUNT_MISMATCH`, 409, with `refund_due_amount`), so a stale screen never pays the wrong cash; nothing owed back is refused (`NOTHING_TO_REFUND`). No partial refunds. |
| Online-paid money | Refunded in cash at the counter; EPRS is never asked. Open item in `plan.md` §2.6. |
| Reason | Optional (up to 500 characters), saved as the refund row's remarks (blank → none). The button is Refund Cash. |
| Ledger | Each refund is a `refund` row of `sh_billing_payments` (positive amount); `paid_amount` drops by it in the same transaction. A cancelled bill keeps its payment status. |
| List | Billing > Refunded list (`/billing/refunds`), its own menu: `GET billing/refunds`, `filter[status]=due` (default, bills owing money back) or `refunded` (bills with a refund), latest cancel first. Each tab has its own permission; without a filter the first allowed tab opens, a tab not allowed is 403. A row still owing money offers Refund (opens it in Refund Only) to staff who may refund. |
| Print | Refund Cash prints the updated Customer Copy as the refund's receipt (`PaymentCopy`): original first, a reprint needs a reason. `BillingPolicy::printPayment()` lets whoever may take that kind of payment (refund: `sh.billing.refund`; due collection: `sh.billing.due.collect`) print its receipt without `sh.billing.print`, so the receipt always prints; a print service failure opens the PDF in a tab. Stamped CANCELLED on a cancelled bill; Total Payment is what was received, then (-)Refund, Due and Refund Due; refund rows show negative in the ledger list. |
| Repeat | Same `idempotency_key` → paid back once. |
| Access | Refund Only: `sh.billing.refund` in the bill's branch. Refunded list: `sh.billing.refund.due.view` (Refund due tab) and `sh.billing.refund.done.view` (Refunded tab); the menu shows with either. Both in the Cashier and Cash in-charge templates; the receipt also prints for whoever may refund. |

## Tasks

### A. API

- [x] 1. `BillingPaymentKind::Refund`; `Billing::refundedAmount()`; ledger docs (`paid_amount` = received − refunded).
- [x] 2. `RefundInvoiceData`, exceptions `RefundAmountMismatch` and `NothingToRefund`, Action `RefundInvoice` (idempotency, row lock, audit `billing.refunded`).
- [x] 3. `SharedPermission::BillingRefund`, `BillingRefundDueView` and `BillingRefundDoneView` (the list's tabs), role templates, `BillingPolicy::refund()` and `viewRefunds()`, limiter `billing-refund`.
- [x] 4. `ListRefunds`, `InvoiceRefundController`, routes `GET billing/refunds` and `POST billing/invoices/{billing}/refunds`; `refunded_amount` on the invoice.
- [x] 5. Print: `stamp` (CANCELLED / PAID / DUE), `refunded`, `refund_due`, Total Payment = received, refund rows negative.

### B. Tests

- [x] 6. `RefundInvoiceTest`: Order Cancel then the whole refund due paid back (ledger, audit), with or without a reason, then `NOTHING_TO_REFUND`; less or more than the refund due (`REFUND_AMOUNT_MISMATCH`) and an active bill; repeat key; permissions (refund apart; each tab with its own, the first allowed by default); the list's two tabs, this branch only; the receipt (CANCELLED, totals, negative refund row); a refunder without the print permission prints their refund's receipt but not another payment's. `RoleTemplateTest` (Cashier template).

### C. Frontend

- [x] 7. `BillingPaymentKind.Refund`, `SharedPermission.BillingRefund`, `refunded_amount`, `REFUND_AMOUNT_MISMATCH` / `NOTHING_TO_REFUND` text; `refundInvoice` / `useRefundInvoice`, `listRefunds` / `useRefunds`.
- [x] 8. Payment history and the receipt print hook moved to `invoices/components/` (`invoice-payment-history.tsx`, `use-payment-receipt.ts`) for Due Collection and Refund Only; refunds show negative, with Refunded and Refund due totals.
- [x] 9. Screen `/billing/refund-only`: scan box (or `?invoice_no=`), summary, payment history, the refund amount (whole refund due, read-only) / Reason (optional), one Refund Cash that also prints the receipt, the latest Customer Copy on the right 3/8. Screen `/billing/refunds` (Refunded list): the Refund due / Refunded tabs the user may see, invoice no links to the bill, Refund opens Refund Only. Two nav entries.

### D. Wrap-up

- [x] 10. `permissions:sync`; backend tests, PHPStan (changed code clean), Pint; frontend typecheck, lint, tests, build.
- [x] 11. `plan.md` §2.6 and status, `brief.md` §1.
