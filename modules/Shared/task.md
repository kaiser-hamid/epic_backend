# Task: Post Order Referral Change

Source: `plan.md` §2.8, `brief.md` §3.11, built 2026-12-14. The previous task (Post Order Discount, done) is in git history (`git show 796965a:modules/Shared/task.md`). **All done 2026-12-14.**

## Rules

| Topic | Rule |
|---|---|
| Form | Billing > Referral Change (`/billing/referral-change`): scan or type the invoice no (kept in `?invoice_no=`); the bill's referring doctor (or Self referral) and second doctor, using the bill form's doctor search and Add Doctor; a required change reason; Save. |
| Rules | As on the bill form: a referring doctor unless self referral, never both; the second doctor optional and different from the first. A doctor newly put on the bill must be active; the bill's own may stay after being deactivated. |
| Not changed | The price, the referral remark and the marketing staff reference (staff: Order Update). No print. |
| Refused | Cancelled bill (`INVOICE_CANCELLED`). Pending discounts and online link payments don't block it (nothing priced changes). |
| History | A save that changes something writes one `referral_changed` row (self referral and each doctor's code and name, before and after) and one audit entry (`billing.invoice_referral_changed`); one that changes nothing writes neither. |
| Access | `sh.billing.referral.change` (Cashier and Cash in-charge templates); it also allows Add Doctor. |

## Tasks

- [x] 1. `ChangeInvoiceReferralData`, `ChangeInvoiceReferral`, `InvoiceReferralController`, `PUT billing/invoices/{id}/referral`; `InvoiceChangeKind::ReferralChanged`, `AuditAction::InvoiceReferralChanged`; permission, templates, `BillingPolicy::changeReferral()`, `DoctorPolicy::create()`.
- [x] 2. `ReferralChangeTest`: change with history and no-op; self-referral rules and required reason; deactivated doctors; cancelled bill and permission.
- [x] 3. `/billing/referral-change`; the bill form's referral fields start from the bill's referral (remark and staff left out); history shows Referral changed.
