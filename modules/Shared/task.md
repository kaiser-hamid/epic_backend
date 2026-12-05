# Task: Phase 4b — discount update, approval, partial online payment

Source: `docs/discount/discount-policy-updates.csv`, `plan.md` Phase 4b and "Decisions taken (2026-12-05, discount
update)". The previous task (Phase 4, bill lines, all done) is in git history (commit `33eeeb3`). Work top to bottom;
tick each task when done. Dev DB: migrations are edited in place and checked with `php artisan migrate:fresh --seed`.
The EPRS side (`payable_amount`) is its own task list in `E:\decus\epic_erp\EPRS\plan.md` (Phase 5d), committed in
that repo.

## Rules (answered 2026-12-05)

| Topic | Rule |
|---|---|
| Disabled | Kept in the database (`is_active`); disabled patient types still show in the list, greyed out; save refuses them. Disabled: HN Card, Hospital Staff (type and policy), Thesis, Dignitaries, Corporate Customers, Concern Doctors' special rate. |
| Rates | Lab to Lab 30 % and Special Doctor & Medical Ward 40 %, on every discount group. Requested Discount and Known Customer/VIP: custom amount or %. |
| Custom discount | One of amount or % is sent; the server computes the other. Covers every exam and service line of every department, not urgent delivery items or consumables; shared in proportion to the line amounts (whole taka, leftover to the first lines, paisa to the first line); the 10-taka floor after it. |
| Discount reference | Staff/Family/Relatives → staff account (`users`), Lab to Lab → `sh_labs`, Special Doctor & Ward → `sh_special_doctor_wards`; searched by code or name, linked to the bill polymorphically for the reports, code and name snapshotted. Labs and doctors / wards are seeded; the marketing dashboard comes later. Thesis is out of scope. |
| No code | Doctor, Director, Corporate, Sister Concern, Vendor: ID card checked by hand; their bill fields go. |
| Approval | Staff, Sister Concern, Vendor, Requested Discount, Known Customer/VIP. The bill saves with the discount, pending. The cash in-charge approves as is, approves with a changed amount/% (smaller, or larger by at most the due), or rejects; final. Whatever is not approved becomes due. One permission per discount; no limit per approver. Name, time and remark kept. "Discount pending approval" printed while pending. |
| Online | The form sends the typed Paid Amount for online bills too; it is what the bKash link charges (`online_payable_amount`, sent as `payable_amount`); the rest is due or the pending discount. EPRS also gets `discount_pending_approval` and shows it on its invoice page. |
| Remarks | Free text on every bill. |

## Tasks

### A. Patient types and policies

- [x] 1. `PatientType`: add `lab_to_lab` (Lab to Lab), `special_doctor` (Special Doctor & Medical Ward),
      `known_customer` (Known Customer / VIP / Political Figure), `hospital_staff` (Hospital Staff). `fields()` keeps
      only `hn_card_no` for HN Card. Drop `fieldLabel()` if nothing else needs it.
- [x] 2. `sh_patient_types` (new migration in Billing): `code` (unique), `sort_order`, `is_active`, timestamps; the
      label stays in the enum. Model `PatientTypeSetting` with the enum cast. The rows are inserted by the
      migration (tests need them too, no seeder): CSV order, HN Card last; HN Card and Hospital Staff inactive.
- [x] 3. Enums `DiscountReferenceType` (`staff`, `lab`, `special_doctor_ward`; labels, `morphAlias()`) and
      `DiscountApproval` (`staff`, `sister_concern`, `vendor`, `requested`, `known_customer`; `label()`,
      `permission()`).
- [x] 4. `sh_discount_policies` (edit the create migration): `is_custom` (default false), `reference_type` (nullable),
      `approval` (nullable). Model casts and fillable; factory states `custom()`, `withMemberList()`,
      `needsApproval()`.
- [x] 5. `DiscountPolicySeeder` per `plan.md` 4b.1: flags on the existing rows; new rows `REQUESTED`, `THESIS`
      (inactive), `LAB_TO_LAB` (30 % ×9), `SPECIAL_DOCTOR_WARD` (40 % ×9), `KNOWN_CUSTOMER`, `HOSPITAL_STAFF`
      (inactive). Sort orders follow the CSV. Update the doc comment (both CSVs as source).
- [x] 6. `ListPatientTypes` / `PatientTypeOption` / `PatientTypeResource`: every type from `sh_patient_types` in
      order with `is_active`; active policies with `is_custom`, `reference` (+ labels), `requires_approval`;
      `forget()` also when patient types change.
- [x] 7. Pricing guard: an inactive patient type is refused on quote and save (`PatientTypeInactive`,
      `PATIENT_TYPE_INACTIVE`, 422).

### B. Remove the reference fields

- [x] 8. Drop `discount_reference_code`, `discount_reference_name`, `corporate_patient_id`, `discount_employee_id`,
      `discount_doctor_id` from the billing migration, model, factory, `PatientTypeField`, `PatientTypeFieldRules`,
      `CreateInvoiceData`, `CreateInvoice` (and its audit), `InvoiceResource`, `BillingFactory`.
- [x] 9. Delete `DiscountReferenceDirectory`, `StaticDiscountReferenceDirectory`, `DiscountReference`,
      `LookupDiscountReferences(Data)`, `DiscountReferenceController`, `DiscountReferenceResource`, the route and the
      provider binding. Update the tests that used them.

### C. Member lists

- [x] 10. `sh_labs` and `sh_special_doctor_wards` (`kind`) migrations, models `Lab` and `SpecialDoctorWard` (morph
      aliases `sh.lab`, `sh.special_doctor_ward`), factories, `DiscountReferenceSeeder` outside production only.
- [x] 11. `GET billing/discount-references/lookup?discount_policy_id=&search=` (`sh.billing.create`): code or name
      search over the policy's reference type (`DiscountReferenceDirectory`), resource `{id, code, name}`.
- [x] 12. Save: `discount_reference_id` in `CreateInvoiceData`; required when the policy has a reference type,
      prohibited otherwise; the active record is found or `DISCOUNT_REFERENCE_NOT_FOUND` (422). `sh_billing` gets
      the morph `discount_reference_type` / `_id`; `sh_billing_discounts` adds `reference_type`, `reference_code`,
      `reference_name`.

### D. Custom discount

- [x] 13. `QuoteInvoiceData` and `CreateInvoiceData`: `custom_discount_amount` (paisa) or `custom_discount_rate_bp`
      (0–10000); exactly one for a custom policy, both prohibited otherwise.
- [x] 14. `ProportionalDiscountAllocator` (Billing/Services, pure; also used by the approval repricing):
      proportional whole-taka shares (leftover taka to the first lines, paisa to the first line), never past a
      line's cap. `InvoicePricer` works out the base and the amount from the rate (half up to the paisa) and refuses
      more than the base (`ValidationException` on the sent field).
- [x] 15. `BillLineInput` / `InvoiceCalculator` / `InvoicePricer`: a custom policy uses the allocator for the policy
      part, then `RoundingDiscountAllocator` as today. `InvoiceTotals` / quote resource return the custom amount
      and rate.

### E. Approval

- [x] 16. Enum `DiscountApprovalStatus` (`not_required`, `pending`, `approved`, `rejected`).
      `sh_billing_discounts` adds `approval` (nullable), `approval_status`, `requested_amount`, `approved_amount`
      (nullable), `decided_by` (→ `users`, nullable), `decided_at`, `decision_remark` (nullable). `CreateInvoice`
      fills them (pending when the policy has an `approval`).
- [x] 17. Permissions in `SharedPermission`: `sh.billing.discount.approve.staff`, `.sister_concern`, `.vendor`,
      `.requested`, `.known_customer` (labels, descriptions, group Billing); role templates: a "Cash In-charge"
      template with all five plus `sh.billing.view`.
- [x] 18. `ListDiscountApprovals` query + `GET billing/discount-approvals?filter[status]=` (default pending): the
      session branch's bills whose approval the user holds, newest first, paginated; resource per `plan.md` 4b.4.
- [x] 19. `ApproveInvoiceDiscount` and `RejectInvoiceDiscount` actions (+ Data: `amount` | `rate_bp`, `remark`;
      reject needs `remark`), controller routes `POST billing/invoices/{billing}/discount/approve|reject`, Policy
      method checking the approval's permission in the bill's branch. Under `lockForUpdate`: active bill, pending
      (`DiscountAlreadyDecided`, `DISCOUNT_ALREADY_DECIDED`), the larger-discount limit (`DiscountExceedsDue`,
      `DISCOUNT_EXCEEDS_DUE`, with the allowed maximum), and the repricing.
- [x] 20. `InvoiceDiscountRepricer` (Billing/Services): shares the new policy part in proportion to each line's
      requested policy discount (whole taka, leftover to the first lines, paisa to the first line), reruns the
      10-taka floor, updates the lines, the bill's `discount_amount`, `amount`, `payment_status`, and the
      discount row. Audit actions `InvoiceDiscountApproved` / `InvoiceDiscountRejected` with old and new values.
- [x] 21. `InvoiceResource`: `discount` block with the approval fields and the member; `allowed_actions` gains
      `approve_discount` / `reject_discount` only through the Policy (the form shows them when the user may decide).
- [x] 22. Print: "Discount pending approval" row on the Customer Copy while pending.

### F. Partial online payment

- [x] 23. `sh_billing.online_payable_amount` (nullable bigint, check `<= amount`) in the payment migration.
      `CreateInvoice`: for Online, `paid_amount` > 0 and ≤ payable, saved as `online_payable_amount` with
      `paid_amount` 0; the due rule (Corporate) applies to the link amount. Update the validation message and the
      `CreateInvoiceData` doc.
- [x] 24. `Billing::awaitsOnlinePayment()`, `isPrintable()` and `OnlinePaymentIncomplete` use the link amount;
      `RecordGatewayPayment` caps at it and sets `partially_paid`, `paid` or `due`; `PaymentStatus` doc.
- [x] 25. `OnlinePaymentRequest` / `OnlinePaymentRequestBuilder` / `EprsPaymentGateway`: send `payable_amount`
      (`online_payable_amount`) and `discount_pending_approval` (the bill's discount is pending).

### G. Remarks, tests, docs

- [x] 26. `sh_billing.remarks` (text, nullable; `max:1000` in `CreateInvoiceData`), in the resource and the audit.
- [x] 27. Tests (only the rules in `plan.md` 4b Tests): patient types and policies; member check and lookup;
      `ProportionalDiscountAllocator` unit cases; approval (pending on save, approve as is, smaller, larger up to the due
      and past it, reject, decided twice, wrong permission or branch, list filtering); partial online (saved, sent,
      status after the link is paid, Corporate refused); update the tests of the removed fields.
- [x] 28. Pint, Larastan, `migrate:fresh --seed`, the Shared, Blood Bank and app tests
      (`php -d memory_limit=1G vendor/bin/pest --compact`).
- [x] 29. Docs: `brief.md` §1 "as built" (patient types, discounts, approval, online), `plan.md` status,
      `modules/BloodBank/workflow.md` schema log (billing columns changed).

## Frontend impact (separate repo, after the backend)

- Patient type dropdown: disabled types greyed out. Policy pick: code + name fields when the policy has a list
  (name from the lookup); Discount (Amt) and Discount (%) when it is custom, each filling the other on Enter from
  the quote. Remove the reference, corporate patient ID, discount doctor and discount employee fields.
- Remarks box, always open.
- Online: Paid amount, Given and Change stay; typing Paid fills Given, Change 0.
- Bill page: approval status and "pending approval"; Cash In-charge menu with the Pending / Approved / Rejected list
  and the Approve (with optional amount or %, filling each other) / Reject (remark) dialog.

## Not in scope (ask first)

- The marketing dashboard for the member lists, discount reports, due collection, Hospital Staff and Corporate
  rates, HN cards.
- Re-sending a bill to EPRS after an approval decision changed its totals (EPRS answers `INVOICE_CONFLICT`), and
  any other EPRS change beyond `payable_amount` and `discount_pending_approval`.
