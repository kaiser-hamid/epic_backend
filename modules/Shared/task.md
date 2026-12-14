# Task: Post Order Discount

Source: `plan.md` §2.3, `brief.md` §3.3, built 2026-12-14. The previous task (Post Order Exam Add, done) is in git history (`git show 5e69a1c:modules/Shared/task.md`). **All done 2026-12-14.**

## Rules

| Topic | Rule |
|---|---|
| What it is | **Decided 2026-12-14:** an **extra (second-layer) discount** the cash in-charge gives on top of the bill's policy, e.g. 5,000 tk at General 25 % (1,250 off) plus an extra 750. The patient type, the policy and each line's policy discount stay. No approval step: it applies at once. |
| Input | A flat amount, or a % **of the bill**: its active exams and services that may be discounted (not needles, tubes, the urgent item or Discount Not Allowed items). A required reason. Each save **replaces** the earlier extra discount; 0 removes it. |
| Pricing | Shared over those lines by line amount (`ProportionalDiscountAllocator`), each line at most what it still costs after its policy discount; each line keeps its policy discount and its earlier rounding; the payable is floored to 10 taka again and any new cut-off is shared as rounding. Stored per line in `sh_billing_items.extra_discount_amount` (part of `discount_amount`); `sh_billing_discounts.amount` stays the policy's part. |
| Limits | The payable never drops below what was paid or is charged on the payment link (`DISCOUNT_EXCEEDS_DUE` with `max_amount`): no refund is created. |
| Exam Add | Exam Add keeps its own discount (General Patient's rates on an approval-needed bill). Saving a Post Order Discount **closes the bill's pending Exam Add discounts as approved, as requested** (decided by the in-charge, remark "Post Order Discount: reason"), so they leave Exam Add approvals. Exam Add approvals' **Make Discount** opens `/billing/post-order-discount?invoice_no=…`. |
| Refused | Cancelled bill (`INVOICE_CANCELLED`); the bill's own policy discount still pending (`APPROVAL_PENDING`: decided on Discount approvals first); online bill waiting for its link payment (`ONLINE_PAYMENT_PENDING`). |
| Print | Save & Print prints the updated Customer Copy only (`ChangeCopy` original, logged per change; a reprint needs a reason). Whoever may print the bill or change its discount may print it. |
| History | One `discount_changed` change row (amounts and extra discount before/after, the % typed, the Exam Adds it approved) and one audit entry (`billing.invoice_discount_changed`). Resubmitting the idempotency key changes nothing. |
| Access | `sh.billing.discount.change` (Cash in-charge template). |
| Invoice in the URL | Every invoice-search screen (Due Collection, Refund Only, Order Update, Order Cancel, Exam Cancel, Exam Add, Post Order Discount) keeps the open invoice in `?invoice_no=`: a reload keeps it, and a link with the number opens it directly (`InvoiceScanBox`). |

## Tasks

### A. API

- [x] 1. Migration: `sh_billing_items.extra_discount_amount`; `BillingItem::policyDiscountAmount()`; Exam Cancel keeps the policy amount without the extra.
- [x] 2. `InvoiceExtraDiscountPricer` (+ `PricedExtraDiscount`), `QuoteInvoiceDiscount`, `ChangeInvoiceDiscount`; `Billing::committedPayable()`; `InvoiceChangeKind::DiscountChanged`, `AuditAction::InvoiceDiscountChanged`.
- [x] 3. `POST billing/invoices/{id}/discount/quote`, `PUT billing/invoices/{id}/discount`; `BillingPolicy::changeDiscount()`, `printChange()` for both kinds; permission and template; `extra_discount_amount` on the bill and its lines, `discount_change_id` on the save.

### B. Tests

- [x] 4. `PostOrderDiscountTest`: amount and % of the bill, each replacing the last, 0 removes; never below paid, waits for the bill's own pending discount; closes pending Exam Adds; permission.

### C. Screens

- [x] 5. `/billing/post-order-discount` (Amt or %, reason, live quote, Save & Print); Make Discount links to it; history shows Discount changed; `InvoiceScanBox` puts `invoice_no` in the URL on every invoice-search screen.
