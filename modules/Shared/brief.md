# Billing Supporting Features — Project Brief

Status: draft, 2026-12-12. Source: the requirements of 2026-12-12 and the legacy Java screenshots in `docs/billing/`.

This brief replaces the Registration & Billing brief, whose work is built. That brief is in git history (`git show b60ec07:modules/Shared/brief.md`), and the **[Qn]** references in `plan.md` point to its §13.

Registration and billing (the counter bill) are almost complete. This brief covers the supporting features around an issued bill: changing it after it is saved, collecting dues, discounts, cancelling, refunds, reprinting receipts, correcting patient details, and the billing reports. The code stays in `modules/Shared` (`Billing`, `Patient`, `TestCatalog`), because every module bills through it.

Items marked **[confirm]** are listed in [section 7](#7-open-questions) and need an answer before the phase that depends on them.

---

## 1. Starting point (as built, 2026-12-13)

These facts limit how the features can be built. Phase 1 confirms them in detail.

| Area | Current behaviour |
|---|---|
| Bill | `sh_billing`: invoice no, branch, `patient_master_id`, patient type, subtotal, discount, `amount`, `paid_amount` (a DB check keeps it `<= amount`), `payment_method` (cash / online), `payment_status` (paid / due / awaiting payment / partially paid / link expired), `status` (active / cancelled, with `cancelled_at`, `cancelled_by`, `cancellation_reason`), `remarks`, `delivery_at`. |
| Bill lines | `sh_billing_items`: one row per test item per bill (`billing_id` + `test_item_id` unique). Rate, discount, rounding share, net, discount group, delivery status and time are snapshotted. The exam name is not: every reader takes `sh_test_items.name` through `test_item_id`. Since Order Update (2026-12-12) a line may carry a `proxy_name`, this bill's display name for the exam: screens and the API show it, bill prints and EPRS keep the catalog name. |
| Referral | `sh_billing_referrals` (one per bill): `doctor_id` (first referral), `second_doctor_id`, `is_self_referral`, `remark`, `referred_by_staff_id` (the marketing / staff reference). |
| Discount | `sh_billing_discounts` (one per bill): the policy snapshot, reference code and name, `approval_status`, requested and approved amounts, who decided and when. The cash in-charge approves pending discounts (`GET billing/discount-approvals`); `InvoiceDiscountRepricer` reprices the lines. |
| Pricing | `InvoicePricer` → `InvoiceCalculator`: policy discount per line, payable floored to 10 taka, the cut-off shared over the exam lines. Save also checks the urgent delivery item and the vacuettes (needles and tubes) the exams need. |
| Payments | Since Due Collection (2026-12-12) every amount received is a row of the payment ledger `sh_billing_payments` (initial cash or online link payment, due collections) or paid back (refunds, since Refund Only on 2026-12-13); `paid_amount` is received minus refunded. Cash is taken at save time and later through Due Collection, and refunds are paid in cash through Refund Only. Online bills are paid through EPRS: `RecordGatewayPayment` records the payment, Refresh Invoice asks EPRS, and `billing:sync-online-payments` runs every minute. |
| Cancel | `POST billing/invoices/{billing}/cancel` with a reason, for any active bill with no test taken yet (`InvoiceTestTaken`; Blood Bank: no case opened; Pathology and Imaging: a placeholder that always allows). Since Order Cancel (2026-12-13) a paid bill may be cancelled: everything paid becomes refund due (`refund_due_amount`); Refund Only, which pays it out, isn't built yet. |
| Invoice list | `GET billing/invoices`, the bill page, preview, Customer Copy preview, prescription, and `POST …/print`. Prints and reprints go through `PrintLogger`, and a reprint needs a reason. |
| Change log | `sh_billing_changes` (since Order Update, 2026-12-12): one row per post-order change of a bill (kind, reason, old/new values, who, when), shown as the bill's history. Audit entries are still written. |
| Invoice lookup by number | `GET billing/invoices/find?invoice_no=` (Order Update), `InvoiceDirectory::idForInvoiceNo()` / `findByInvoiceNo()`. Blood Bank opens a case from a scanned or typed invoice no (`OpenCaseForInvoice`): this is the "invoice-search workflow" the forms below follow. |
| Patient | `sh_patient_master`, `patient_no` from Numbering. The API has list, create, lookup and show. **There is no update.** Bills store only `patient_master_id`, so an issued bill shows the patient's current details. |
| Who reads exam names | The bill print (`InvoicePrintBuilder`), the invoice API (`InvoiceItemResource`), the EPRS payment request (`OnlinePaymentRequestBuilder`), and Blood Bank (its own `bb_billable_items.test_item_name` copy of the catalog name). Sample Collection, the lab and radiology departments, and reports don't exist yet. |
| Roles | Role templates `Cashier` and `Cash in-charge` (`SharedRoleTemplate`). Templates only fill the admin UI; access is checked per permission and per branch. |

---

## 2. How these features fit the app

### 2.1 Not the legacy menu structure

The legacy application puts each form and each report in its own menu. This app doesn't copy that. A listing and the actions on its records share one feature screen. So:

- **Transactional forms** use the invoice-search pattern below, or are actions on the invoice list or the bill page, whichever fits.
- **Reports** are listings with filters, pagination and export, not separate forms.
- Existing screens, components, services and rules are reused (the invoice list, the bill page, `InvoicePricer`, the discount approval list, `PrintLogger`). Nothing is built twice.
- Everything stays consistent with the finished Registration & Billing screens.

### 2.2 The invoice-search workflow (shared)

It works as Blood Bank's open-case-from-invoice screen does:

1. Open the form. An **Invoice No** field has focus as soon as the page loads.
2. Type or scan the invoice no and press **Enter**.
3. The invoice is fetched and shown with the details this form needs.
4. The user makes the change and saves. The bill is re-read and shown again.

Patient Demography Modification follows the same steps with a **Patient ID** instead.

### 2.3 Roles

| Legacy role | Here | Does |
|---|---|---|
| Cash Executive | `Cashier` template [confirm] | Due collection, refunds, post-order exam add (general discount), referral change, receipts |
| Cash In-charge | `Cash in-charge` template | Order cancel, post-order exam cancel, approving exam adds on bills with a non-general discount, discount approvals |

Every action gets its own new permission (names such as `sh.billing.due.collect` or `sh.billing.refund`, to be decided in the plan), checked in the bill's branch. The templates only bundle them.

### 2.4 Rules for every post-order change

- One `DB::transaction` per change, holding a row lock on the bill. Totals, paid amount, due, discount and refund are recomputed on the server only, through the existing pricer and calculator.
- An issued bill is never silently rewritten. Every change is audit-logged with its old and new values, who made it, when, and the reason where one is asked. It also keeps a history that can be listed per bill, which the reports below are built from.
- Cancelled amounts and refunds are recorded as records of their own. Lines and money are never hard-deleted.
- A cancelled bill can't be changed (no collection, discount, exam add or update), except for the refund it is owed.

---

## 3. Features

| # | Feature | Screenshot (`docs/billing/`) | Search by | Operated by | Phase |
|---|---|---|---|---|---|
| 3.1 | Order Update | `Order Update.png` | Invoice no | [confirm] | 1 (structure), 2 |
| 3.2 | Due Collection (Regular) | `Due Collection (Regular).png` | Invoice no | Cash Executive | 2 |
| 3.3 | Post Order Discount | `Post Order Discount.png` | Invoice no | Discount approver | 2 |
| 3.4 | Refund Only | `Refund Only.png` | Invoice no (scan) | Cash Executive | 2 |
| 3.5 | Order Cancel | `Order Cancel.png` | Invoice no | Cash In-charge | 2 |
| 3.6 | Post Order Exam Add | `Post Order Exam Add.png` | Invoice no | Cash Executive (+ Cash In-charge approval) | 2 |
| 3.7 | Corporate Due Collection | `Corporate Due Collection.png` | — | — | 5 (deferred) |
| 3.8 | Due Collection (B2B) | `Due Collection (B2B).png` | — | — | 5 (deferred) |
| 3.9 | Discount Only (B2B) | `Discount Only (B2B).png` | — | — | 5 (deferred) |
| 3.10 | Post Order Exam Cancel | `Post Order Exam Cancel.png` | Invoice no | Cash In-charge | 2 |
| 3.11 | Post Order Referral Change | `Post Order Referral Change.png` | Invoice no | [confirm] | 2 |
| 3.12 | Money Receipt | `Money Receipt.png` | Invoice no (invoice list) | Cash Executive | 3 |
| 3.13 | Patient Demography Modification | `Patient Demography Modification.png` | Patient ID | [confirm] | 2 |

### 3.1 Order Update (structural priority: plan first)

The invoice-search workflow (§2.2). Authorised users can change:

- **Remarks** (`sh_billing.remarks`).
- **Marketing referral**: the staff reference (`sh_billing_referrals.referred_by_staff_id`).
- **Other invoice-level information** that doesn't change the price [confirm which: e.g. delivery time].
- **Exam display name (proxy exam name)** per exam line.

**Proxy exam name.** For one bill, an exam can show a different name, e.g. `CBC` billed as `Complete Blood Count`.

- The exam master (`sh_test_items.name`) never changes. The proxy name belongs to that bill's line only.
- When a line has a proxy name, it is shown **everywhere the exam appears for that bill**: Sample Collection, the Laboratory department, the Radiology department, the Report section and the generated reports. With no proxy name, the original name is shown.
- It is a structural requirement, not just a field on a form. Today every reader takes the name from the catalog (§1), and the downstream modules don't exist yet. So the rule has to be defined once in Billing: one "display name of a billed exam" that every module reads through the Billing contract (`InvoiceDirectory` or a successor), never from `sh_test_items`.

**Before any code**, Phase 1 delivers the proposed structure and an impact analysis covering:

1. Where the proxy name is stored (on the bill line, so it stays with that invoice), its length, and whether it can be cleared back to the original.
2. Every place that reads an exam name today (print, API, EPRS request, Blood Bank), and the contract the future Sample Collection, Lab, Radiology and Report modules will use.
3. Which bill copies print it: the Customer Copy, the Lab Copy and the Non-Lab Copies [confirm].
4. Whether a reprint of an earlier copy shows the new name, and whether the name can change after a sample is collected or a report is issued [confirm].
5. Audit and history: the old and new name, who changed it and when.

### 3.2 Due Collection (Regular)

The invoice-search workflow. It shows the bill, its payable, what has been paid and the **outstanding amount**, and collects the due.

- **First scope: cash only.** The collection workflow, validation and a recorded transaction per collection. The amount must be more than 0 and no more than the due. A cancelled or fully paid bill is refused.
- Each collection is its own payment record (amount, method, who took it, when, branch), so that `paid_amount` is the sum of the bill's payments, and Money Receipt and the Collection report can list them. This needs the payment ledger missing today (§1).
- The payment method is designed so online methods can be added later without reworking the cash path. Patients paying a due online from home is already planned: the EPRS minute sync records those payments.
- **Online payment methods are discussed before they are implemented**, once the cash workflow is designed.
- [confirm] whether a collection prints a money receipt, and whether each collection has its own receipt number.

### 3.3 Post Order Discount

The invoice-search workflow. It shows the bill's discount (the policy, the amount and the approval status), and authorised users change the discount on the issued bill.

- **No approval step.** The person doing this is the one who approves discounts, so the change applies at once.
- The lines are repriced through the existing repricer and calculator (policy discount, then the 10-taka floor). The due changes to match.
- **Decided 2026-12-14:** it is an **extra discount on top of the policy** (amount, or a % of the bill), replacing the earlier extra; the patient type and policy stay.
- A discount that would bring the payable below what is already paid is refused, with the largest amount allowed: no refund is created.
- Refused while the bill's own discount is pending. It closes the bill's pending Exam Add discounts as approved (Exam Add approvals' Make Discount opens it).

### 3.4 Refund Only

Refund Only pays out money that is owed after a cancellation. **It never cancels anything itself.**

1. The Cash In-charge cancels the whole order (§3.5) or one or more exams (§3.10).
2. The cancelled bill or lines become eligible for a refund and are listed in **Refund Only**.
3. The Cash Executive finds the invoice, preferably by scanning the invoice no or typing it.
4. The system shows the refundable amount and its details.
5. The Cash Executive processes the refund, and it is recorded (amount, method, who, when).

- The refundable amount is what was paid minus what the bill still owes after the cancellation. [confirm] whether a cancelled exam on a bill with a due first reduces the due, so that only the excess is refundable.
- A refund is never more than the refundable amount, and an invoice is never refunded twice.
- [confirm] how an online-paid bill is refunded: in cash at the counter, or back through EPRS.

### 3.5 Order Cancel

For the Cash In-charge. The invoice-search workflow shows the bill, and the Cash In-charge cancels the whole order with a reason.

- It extends today's cancel (unpaid bills only) to bills with payments: the cancel is recorded, and whatever was paid becomes refundable in Refund Only.
- [confirm] what happens when the bill already opened a module record (a Blood Bank case, later a sample or report): it is refused as today, or the record is closed first.

### 3.6 Post Order Exam Add

The Cash Executive adds one or more exams to an issued bill. The invoice-search workflow shows the existing lines, the user picks more exams (the same test picker as the bill form), and the bill is repriced: amount, discount and outstanding.

- The usual save rules still apply: no test billed twice, urgent lines matched by the urgent delivery item, and the vacuettes the new exams need.
- **Approval depends on the bill's discount:**
  - **General discount:** the Cash Executive adds the exams with no further approval.
  - **Any other discount type:** the change waits for the **Cash In-charge's approval**. Not every exam add can skip approval.
- [confirm] whether the added amount is collected at once or left as due, how a pending add is shown (on the discount approval list or its own list), and what the bill shows until it is approved.
- [confirm] whether the 10-taka floor is recomputed over the whole bill (changing earlier lines' rounding shares) or only over the new lines, and whether a new prescription photo is needed.

### 3.7 Corporate Due Collection (deferred)

Required, and discussed in detail later. It stays in the Billing architecture. It is related to corporate / B2B bills, where the company rather than the patient owes the due, and to the outstanding balance per corporate (`sh_corporates`). **Its business workflow isn't implemented until it is discussed.**

### 3.8 Due Collection (B2B) (deferred)

Required, and discussed in detail later. It is related to B2B bills and corporate accounts (e.g. Lab to Lab, `sh_labs`). **It isn't implemented yet.**

### 3.9 Discount Only (B2B) (deferred)

Required, and discussed in detail later. **It isn't implemented until the B2B discount workflow is discussed.**

### 3.10 Post Order Exam Cancel

For the Cash In-charge. The invoice-search workflow shows every exam line, and the Cash In-charge cancels one or more of them with a reason.

- The cancelled lines stay on the bill, marked cancelled with who, when and why. They aren't deleted. The bill is repriced without them, including the urgent delivery item and the vacuettes the remaining exams still need [confirm whether those are cancelled with them].
- Whatever the patient overpaid as a result becomes refundable in **Refund Only**. The refund itself is done separately, by the Cash Executive (§3.4).
- [confirm] whether an exam can be cancelled once its sample is collected, its record opened (e.g. a Blood Bank case) or its report issued, and whether cancelling the last exam is an order cancel.

### 3.11 Post Order Referral Change

The invoice-search workflow shows the current referral, and the user changes the **First Referral** (`doctor_id`) and the **Second Referral** (`second_doctor_id`), using the same doctor search as the bill form, including Add Doctor.

- Nothing else on the bill changes.
- **Built 2026-12-14:** self referral is editable here (the legacy "Self" button); the referral remark is not, and the marketing staff reference stays in Order Update (§3.1). One required change reason covers the save.

### 3.12 Money Receipt

The legacy form reprints duplicate money receipts. The existing **invoice list** may already cover it:

- searching by invoice number,
- seeing the payment information,
- reprinting a duplicate (already logged by `PrintLogger` as a reprint, with a reason).

Decided 2026-12-14: the invoice list is the Money Receipt, under Billing > Reports, with no new page. It adds the legacy copy selection (Customer Copy, Lab Copy, each Non-Lab department's slip; show or print only those), the payment and change history on the bill page with a reprint of each receipt, and status, date and balance (due, refund due) filters.

### 3.13 Patient Demography Modification

This form searches by **Patient ID** (`patient_no`), not by invoice no.

1. Open the form. The Patient ID field has focus.
2. Type the Patient ID and press **Enter**.
3. The patient's current details are shown.
4. Authorised users change the demographic details and save.

Editable: **name, age, date of birth, NID number, address, phone number**, and the other demographic fields the patient profile has (e.g. gender [confirm]: some exams are limited by gender).

- It changes the patient record only, not the details of issued invoices. Bills store only the patient id today (§1), so an old bill reprints with the new details. **Built 2026-12-14** without a snapshot, gender editable; [confirm] whether issued bills must keep the details they were issued with.
- **Built as a list (2026-12-14):** Patient no (exact, focused on load) and a name / phone / address search, applied on Enter or blur; each row's menu has Edit; the patient no is read-only.
- Age and date of birth stay consistent, and age is shown with `AgeLabel`.
- Every change is audited with its old and new values. It needs a new patient update endpoint (e.g. `PATCH /api/patients/{patient}`) with its own permission.

---

## 4. Reports and listings

| Report | Shows |
|---|---|
| Cancel Invoice Report | Cancelled bills and cancelled exams: who, when, why, and the amount |
| Outstanding Report | Bills with a due, with their outstanding amount |
| Collection | Money taken: at billing, due collections and online payments, by method |
| Due | Dues created and collected in a period |
| Discount | Discounts given, including post-order changes, by policy, reference and approver |
| Refund | Refunds paid, and refunds still owed |
| Others | [confirm] which reports are meant |

- Each report is a listing in the Billing module, using the shared table, filters, pagination and export, and the shared list format (`meta: page_index, page_size, page_count, row_count`). No new module.
- Exports are audit-logged. Every report is limited to the user's branch unless a permission allows more.
- **The columns, filters, totals and exports are not decided yet.** `docs/billing/` has screenshots of the forms only, with no report screenshots [confirm]. They come from the legacy report screenshots, once supplied, and from the tables built in Phase 2.

---

## 5. Phases

1. **Structural analysis.** Review the built Registration & Billing code and every screenshot in `docs/billing/`. Map the tables and the bill–line relations. Analyse the downstream effect of proxy exam names. Propose the schema and workflow changes for Order Update and for the payment and refund records the other features need. **Present the plan before writing code.**
2. **Core transactional features:** Order Update, Due Collection (Regular), Post Order Discount, Order Cancel, Post Order Exam Cancel, Refund Only, Post Order Exam Add, Post Order Referral Change, Patient Demography Modification.
3. **Existing feature integration:** Money Receipt through the invoice list if it fits. Review the listing / action structure and list the changes it needs.
4. **Reports:** Cancel Invoice, Outstanding, Collection, Due, Discount, Refund, Others.
5. **Deferred B2B features**, only after their requirements are discussed: Due Collection (B2B), Corporate Due Collection, Discount Only (B2B).

---

## 6. Development rules for this work

- Read the code and its conventions first (`CLAUDE.md`). Use `docs/billing/` as the main reference for the UI and the workflow, but follow this app's structure, not the legacy one.
- Reuse the existing components, services, validation rules and relations. Don't build anything twice, and don't add abstractions that aren't needed.
- Role-based access is required, especially to keep apart what the Cash Executive and the Cash In-charge may do.
- Invoice totals, paid amounts, dues, discounts and refunds stay correct after every operation. Related financial records are written in one transaction.
- Every post-order change keeps its history and is audit-logged.

---

## 7. Open questions

1. **Order Update fields** (§3.1): which invoice-level fields besides remarks and the marketing referral, and who may use the form?
2. **Proxy name reach** (§3.1): does the Customer Copy print the proxy name too? Does a reprint show the new name? Can it change after a sample is collected or a report is issued?
3. **Roles** (§2.3): is the Cash Executive the `Cashier` template? Who operates Order Update, Referral Change and Patient Demography Modification?
4. **Receipts** (§3.2, §3.12): does every due collection print a money receipt with its own number? Is the duplicate receipt per payment or per bill?
5. **Online due collection** (§3.2): to be discussed after the cash workflow: which methods, and how they relate to the planned EPRS due payments.
6. **Overpayment** (§3.3, §3.10): when a discount or an exam cancel takes the payable below what was paid, does the difference become refundable? Does a cancelled exam reduce the due first?
7. ~~**Post Order Discount scope** (§3.3)~~: decided 2026-12-14, an extra discount on top of the policy (see §3.3).
8. **Exam add approval** (§3.6): where does a pending add wait, what does the bill show until it is approved, and is the added amount collected at once?
9. **Rounding on exam add** (§3.6): is the 10-taka floor recomputed over the whole bill or only the new lines?
10. **Cancel limits** (§3.5, §3.10): cancelling a bill or exam whose record is opened (Blood Bank case), sample collected or report issued; cancelling the last exam; the urgent delivery item and vacuettes of cancelled exams.
11. **Online refunds** (§3.4): cash at the counter, or back through EPRS?
12. **Patient history** (§3.13): must issued bills keep the patient details they were issued with? Is gender editable?
13. **Reports** (§4): which reports does "Others" mean? Can the legacy report screenshots be added to `docs/billing/`?
14. **B2B** (§3.7–3.9): requirements to be discussed before Phase 5.
