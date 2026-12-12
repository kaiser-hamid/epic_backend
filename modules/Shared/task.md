# Task: Order Update (proxy exam names)

Source: `plan.md` §2.1 and the foundation pieces it needs (§2.0), `brief.md` §3.1, decided 2026-12-12. The previous task (Config > Marketing, all done) is in git history (`git show b60ec07:modules/Shared/task.md`). Work top to bottom; tick each task when done. **All done 2026-12-12.** Dev DB: migrations are edited in place and checked with `php artisan migrate:fresh --seed`.

## Rules (decided 2026-12-12)

| Topic | Rule |
|---|---|
| Form | Scan or type the invoice no and press Enter (the field has focus on load). The bill is found in the session branch only (`INVOICE_NOT_FOUND`, 404). |
| Editable | Remarks, the marketing staff reference (`referred_by_staff_id`), and a proxy name per bill line. Nothing that changes the price, the patient or the referral doctors. |
| Proxy name | Kept on the line (`sh_billing_items.proxy_name`); the exam master never changes. Trimmed; blank, or equal to the catalog name, clears it. At most 255 characters. |
| Where it shows | Software screens: the API sends the display name (proxy, else catalog) as `name`, plus `catalog_name` and `proxy_name`. **Never printed** on bill copies, and not sent to EPRS: both keep the catalog name. |
| Cancelled bill | Refused (`INVOICE_CANCELLED`, 409). |
| History | Each save that changes something writes one `sh_billing_changes` row (`order_updated`, old and new values, optional reason, who, when) and one audit entry. A save with no change writes nothing. |
| Access | `sh.billing.update` in the bill's branch, in the Cash in-charge template. Lookup needs `sh.billing.view`. |

## Tasks

### A. Schema and models

- [x] 1. `sh_billing_items.proxy_name` string(255), nullable (in `2026_11_09_000003_…` with the other line columns).
- [x] 2. Migration `2026_12_12_165408_create_sh_billing_changes_table`: `billing_id`, `branch_id`, `kind`, `reason` (500, nullable), `details` jsonb, `created_by`, timestampsTz; indexes (`billing_id`), (`branch_id`, `kind`, `created_at`).
- [x] 3. Enum `InvoiceChangeKind` (`OrderUpdated` = `order_updated`, `label()`).
- [x] 4. Model `BillingChange` (casts, `billing()`, `creator()`); `Billing::changes()`; `BillingItem::displayName()` and `proxy_name` fillable.
- [x] 5. `SharedTransactionalData::tables()` gets `sh_billing_changes`.

### B. API

- [x] 6. `FindInvoiceData` (`invoice_no`) and query `FindInvoiceByNumber` (session branch, the `ShowInvoice` relations plus `changes.creator`); exception `InvoiceNotFound` (`INVOICE_NOT_FOUND`, 404).
- [x] 7. `UpdateInvoiceData` (`remarks`, `referred_by_staff_id`, `items[{id, proxy_name}]` as `Optional`; `reason`) and Action `UpdateInvoice` (row locks, `InvoiceCancelled` 409, foreign line → validation error, normalised proxy names, changed values only, change row + audit `AuditAction::InvoiceUpdated`).
- [x] 8. `InvoiceController::find()` / `::update()`; routes `GET billing/invoices/find` (before `invoices/{billing}`) and `PATCH billing/invoices/{billing}`; `billing-update` rate limiter.
- [x] 9. `SharedPermission::BillingUpdate` (`sh.billing.update`) in the Cash in-charge template; `BillingPolicy::update()`. No `InvoiceAction::Update`: Order Update is its own screen, not a button on the bill, so `allowed_actions` is unchanged; the screen shows a cancelled bill read-only and the backend refuses it (`INVOICE_CANCELLED`).
- [x] 10. Resources: `InvoiceItemResource` sends the display name as `name`, plus `catalog_name` and `proxy_name`; `InvoiceResource` sends `changes` when loaded (`BillingChangeResource`); `InvoiceReferralResource` sends the marketing staff's `employee_id` and `designation` too (the form starts with the saved staff picked).

### C. Tests

- [x] 11. `Tests/Feature/Billing/UpdateInvoiceTest.php`: lookup found / other branch / unknown; save remarks, staff and proxy names (API name and catalog name, catalog untouched, change row and audit); blank and same-as-catalog clear; cancelled → 409; foreign line → 422; no permission → 403; no change writes nothing.
- [x] 12. `PrintInvoiceTest.php`: a line with a proxy name prints its catalog name.

### D. Frontend (`E:\decus\epic_erp\frontend`)

- [x] 13. Move the scan box to `components/scan-lookup-box.tsx`; Blood Bank's `InvoiceScanBox` wraps it (its screens don't change).
- [x] 14. Billing API layer: `findInvoiceByNumber` / `useFindInvoiceByNumber`, `updateInvoice` / `useUpdateInvoice`, the new line and history fields, error texts, `SharedPermission.BillingUpdate`; `StaffFields` takes any field path and an `initial` staff.
- [x] 15. Order Update screen and page (`/billing/order-update`): scan box with focus, invoice summary, the form (remarks, staff, proxy names per line, optional reason), save, history; Billing nav entry.

### E. Wrap-up

- [x] 16. `php artisan migrate:fresh --seed`, `php artisan permissions:sync`, the billing tests, `./vendor/bin/phpstan analyse`, `vendor/bin/pint --dirty --format agent`; frontend lint, typecheck and build.
- [x] 17. Update `brief.md` §1 (bill lines now keep a proxy name; the change log exists) and `plan.md` status.
