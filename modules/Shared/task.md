# Task: Due Collection (Regular), cash, with the payment ledger

Source: `plan.md` §2.2 and the ledger of §2.0, `brief.md` §3.2, decided 2026-12-12. The previous task (Order Update, done) is in git history (`git show 7906992:modules/Shared/task.md`). Work top to bottom; tick each task when done. **All done 2026-12-12.**

## Rules (decided 2026-12-12)

| Topic | Rule |
|---|---|
| Form | Scan or type the invoice no and press Enter (focused on load); the session branch's bill only (`INVOICE_NOT_FOUND`). |
| Amount | Cash only, whole taka on screen, paisa in the API: at least 1 paisa, at most the due (`PAYMENT_EXCEEDS_DUE` with `due_amount`; nothing on a paid bill). A cancelled bill is refused (`INVOICE_CANCELLED`). |
| Online bill | The payment link is ignored: no gateway call; the cash goes on the bill like any other payment. Open item in `plan.md` §2.2. |
| Ledger | Every amount received is a `sh_billing_payments` row; `paid_amount` is their sum, kept in the same transaction. |
| Given / Change | Screen calculator only; not saved. |
| Print | The updated Customer Copy only, as the payment's receipt (`PaymentCopy`): original first, a reprint needs a reason. The Customer Copy lists every collection. |
| Repeat | Same `idempotency_key` → the money is taken once. |
| Access | `sh.billing.due.collect` in the bill's branch (Cashier and Cash in-charge templates); printing needs `sh.billing.print`. |

## Tasks

### A. Ledger

- [x] 1. Migration `2026_12_12_172822_create_sh_billing_payments_table` (`amount > 0` CHECK on PostgreSQL).
- [x] 2. Enum `BillingPaymentKind` (`initial`, `due_collection`, `label()`); model `BillingPayment`; `Billing::payments()` and `Billing::recordPayment()`; morph alias `sh.billing_payment`; `SharedTransactionalData`.
- [x] 3. `CreateInvoice` writes the initial cash row; `RecordGatewayPayment` writes each online increase with its transaction no.

### B. API

- [x] 4. `CollectDueData`, exception `PaymentExceedsDue`, Action `CollectInvoiceDue` (idempotency, row lock, audit `billing.due_collected`).
- [x] 5. `SharedPermission::BillingDueCollect`, role templates, `BillingPolicy::collectDue()`, limiter `billing-due-collect`.
- [x] 6. `BillingPrintDocumentType::PaymentCopy`, Action `PrintInvoicePayment`; the Customer Copy lists the ledger (`collections`).
- [x] 7. `InvoiceDueController` + routes `POST billing/invoices/{billing}/payments` and `…/payments/{payment}/print` (scoped); `BillingPaymentResource`, `payments` on the invoice (post-order lookup and saves).

### C. Tests

- [x] 8. `CollectInvoiceDueTest`: parts until paid (ledger, status, audit); over the due and on a paid bill; cancelled; repeat key; permission; online bill without a gateway call; receipt original then duplicate, Customer Copy only, listing both collections; a payment only under its own bill.
- [x] 9. Ledger rows from `CreateInvoiceTest` (cash) and `OnlinePaymentTest` (gateway increases); `RoleTemplateTest` (Cashier template).

### D. Frontend

- [x] 10. `InvoiceSummary` moved to `invoices/components/invoice-summary.tsx` (Order Update and Due Collection).
- [x] 11. API layer: `collectInvoiceDue` / `useCollectInvoiceDue`, `printInvoicePayment` / `usePrintInvoicePayment`, `InvoicePayment` + `payments`, `BillingPaymentKind`, `SharedPermission.BillingDueCollect`, `PAYMENT_EXCEEDS_DUE` text.
- [x] 12. Screen `/billing/due-collection`: scan box, summary, payment history, Payment / Given / Change / remarks, one Save that also prints the receipt (no reprint per payment line); the latest Customer Copy on the right 3/8; nav entry.

### E. Wrap-up

- [x] 13. `migrate:fresh --seed`, `permissions:sync`, Shared and Blood Bank tests, PHPStan, Pint; frontend typecheck, lint, tests, build.
- [x] 14. `plan.md` §2.2 and status, `brief.md` §1.
