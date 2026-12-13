# Task: Order Cancel

Source: `plan.md` §2.4, `brief.md` §3.5, built 2026-12-13. The previous task (Due Collection, done) is in git history (`git show 097b022:modules/Shared/task.md`). **All done 2026-12-13.**

## Rules

| Topic | Rule |
|---|---|
| Form | Scan or type the invoice no and press Enter (focused on load); the session branch's bill only (`INVOICE_NOT_FOUND`). The same lookup as Order Update and Due Collection. |
| What may be cancelled | Any active bill, paid or not, as long as no test on it has been taken (`INVOICE_TEST_TAKEN`). Each test type's module answers through `InvoiceCancellationCheck`: Blood Bank refuses once a case was opened from the bill. Pathology, Imaging and the other test types have no module yet and go through `NoTestTakenPlaceholder`, which always allows; each module replaces it with its own check when its case opening is built. A cancelled bill is returned unchanged. |
| Money | Everything paid becomes refund due (`refund_due_amount` = `paid_amount`); the due becomes 0. The ledger is untouched; Refund Only (§2.6) pays the refund out. |
| Online bill | The payment link is closed at EPRS first. A payment EPRS reports meanwhile is recorded, and the cancel goes on (it is refunded with the rest). |
| Reason | Required (3–500 characters), kept on the bill, in the history and in the audit log. |
| History | One `order_cancelled` change row (status and refund due, before and after) and one audit entry (`billing.invoice_cancelled`). |
| Access | `sh.billing.cancel` in the bill's branch (now in the Cash in-charge template). |

## Tasks

### A. API

- [x] 1. `InvoiceChangeKind::OrderCancelled`; `Billing::refundDueAmount()`; `dueAmount()` clamped at 0, 0 once cancelled; `isCancellable()` no longer looks at payments.
- [x] 2. `CancelInvoice`: paid bills cancel; a payment found while closing the link is recorded and the cancel goes on; change row; returns the bill with its history. `InvoiceHasPayment` removed.
- [x] 3. `refund_due_amount` on `InvoiceResource`; `sh.billing.cancel` description and group (Post-order changes); Cash in-charge template.

- [x] 3a. The cancel rule no longer reads `opens_record` (every Lab and Imaging exam is a `process` line, so it refused them as "opened a Blood Bank case"). `InvoiceCancellationGate` asks each test type's `InvoiceCancellationCheck` (`BloodBankCancellationCheck`: no case opened from the bill), else `NoTestTakenPlaceholder` (always allows). `ShowInvoice` marks the bill (`markTestsUntaken()`), so `allowed_actions` offers Cancel only on bills it loaded. `InvoiceOpenedRecord` → `InvoiceTestTaken` (`INVOICE_TEST_TAKEN`).

### B. Tests

- [x] 4. `CancelInvoiceTest`: a paid Pathology bill cancels (placeholder) with refund due = paid and its history row; `OpenCaseFromInvoiceTest`: a bill whose Blood Bank case is open offers no Cancel and is refused; an online payment found while closing the link is recorded and the bill cancels with it as refund due; permission.

### C. Frontend

- [x] 5. `InvoiceChangeKind.OrderCancelled`, `refund_due_amount`, the change values; `INVOICE_HAS_PAYMENT` text removed.
- [x] 6. `InvoiceChangeHistory` moved to `invoices/components/invoice-change-history.tsx` (Order Update and Order Cancel); `InvoiceSummary` shows the refund due; `InvoiceCancelButton` says what becomes refund due and takes `onCancelled`.
- [x] 7. Screen `/billing/order-cancel`: scan box, summary, cancel (or why it can't be), exams, history; nav entry.

### D. Wrap-up

- [x] 8. `permissions:sync`; backend tests, PHPStan (no new errors), Pint; frontend typecheck, lint, tests; the build compiles, then stops on Next.js's own security-version check (the installed Next.js is flagged; not this change).
- [x] 9. `plan.md` §2.4 and status, `brief.md` §1.
