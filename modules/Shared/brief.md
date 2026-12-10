# Registration & Billing — Project Brief

Status: draft, 2026-11-29. Source: `insctruction.md`, the discount policy scans in `docs/discount/`, and the legacy exam setup notes in `docs/exam-setup/README.md`.

Registration and billing were built with only enough features to run the Blood Bank module. This brief describes what is needed to turn them into a full counter billing module for every department: Pathology, Imaging, Blood Bank, Dental and Outsourcing. The code lives in `modules/Shared` (`Billing`, `TestCatalog`, `Patient`), because every module bills through it.

Items marked **[confirm]** are listed in [section 13](#13-open-questions) and need an answer before the phase that depends on them.

---

## 1. What exists today (as built)

| Area | Current behaviour |
|---|---|
| Patient | `sh_patient_master`. A patient is registered on the bill when new, or picked when returning. `patient_no` comes from the Numbering service. |
| Catalog (Phase 1, built) | Test Type › Department › Test Item. `TestType` enum (`lab`, `imaging`, `blood_bank`, `dental`, `outsourcing`) on `sh_departments.test_type`; `sh_departments.kind` (`process` opens the test type module's record, `charge` doesn't). `sh_test_items` (`code`, `name`, `short_name`, `rate`, `discount_group`, optional per-item `discount_rate_bp` override; Phase 4: `kind` = `exam` / `consumable` / `urgent_delivery` / `service`, `normal_delivery_hours`, `urgent_delivery_hours`, `gender`, and the urgent line range `urgent_min_lines`–`urgent_max_lines`). Blood Bank has Blood Component and Blood Bank Service (process) and Blood Bank Charge (charge); its items are `service`. Urgent delivery items are coded `DC` + their rate in taka (`DC050`) and kept under Service Charges (`SERV`) on their own screen (Configuration > Urgent Delivery); DC050 (exactly 1 urgent line, 50 tk), DC100 (exactly 2, 100 tk) and DC150 (3 or more, 150 tk) are seeded. The rooms of non-lab departments are kept per branch in `sh_department_rooms`. The Lab room is `sh_branches.lab_room_no` (no longer printed). |
| Patient type and discount (Phase 1, updated in Phase 4b) | `PatientType` enum; `sh_patient_types` keeps each type's dropdown order and `is_active` (rows inserted by migration). Disabled types (Hospital Staff, HN Card) are listed greyed out and refused on quote and save (`PATIENT_TYPE_INACTIVE`). Only HN Card has a bill field (`hn_card_no`). Doctors show their ID card, checked by hand; nothing is stored. Corporate allows no due (`DUE_NOT_ALLOWED`, cash or online). `sh_discount_policies` is the CSV discount table: one row per policy of one patient type, one rate per discount group, plus `is_custom`, `reference_type` and `approval`. A bill takes at most one active policy of its type, snapshotted in `sh_billing_discounts`. Lab to Lab is 30 % and Special Doctor & Medical Ward 40 % on every group. Dignitaries, Corporate Customers, Concern Doctors, Thesis and Hospital Staff are seeded inactive. A free-text `remarks` is kept on every bill. |
| Discount references (Phase 4b, extended 2026-12-06) | Staff/Family/Relatives, Corporate, Lab to Lab, Sister Concern, Vendor, the three Director & Shareholder policies and Special Doctor & Ward are given for a record (`DiscountReferenceType`): an active staff account (`users`, employee id as the code, as for the marketing employee), or an entry of a marketing list: a corporate (`sh_corporates`), a lab (`sh_labs`), a vendor (`sh_vendors`), a sister concern (`sh_sister_concerns`), a director or shareholder (`sh_director_shareholders`, with a `kind`), or a special doctor / medical ward (`sh_special_doctor_wards`, with a `kind`). The form searches by code or name (`GET /api/billing/discount-references/lookup`) and sends the picked `discount_reference_id`; save checks it again (`DISCOUNT_REFERENCE_NOT_FOUND`). The bill links the record polymorphically (`sh_billing.discount_reference_type` / `_id`, morph aliases `sh.user`, `sh.corporate`, `sh.lab`, `sh.vendor`, `sh.sister_concern`, `sh.director_shareholder`, `sh.special_doctor_ward`) for the discount reports, and `sh_billing_discounts` snapshots its code and name. Doctor policies take no reference. Thesis is out of scope. |
| Config > Marketing (built 2026-12-06) | The marketing team keeps the six lists (code, name, status, address, phone, plus `kind` on directors & shareholders and special doctors & wards) through `/api/marketing/{list}`: list with search, status and kind filters, add, edit, activate / deactivate, and soft delete, which is refused once a bill names the entry (`DISCOUNT_REFERENCE_IN_USE`). Codes are generated on create (Numbering sequence `sh.discount_reference`, one counter per list): the list's three-letter prefix and four digits, `COR0001` corporates, `LAB` labs, `VEN` vendors, `SCN` sister concerns, `DSH` directors & shareholders, `SDW` special doctors & wards; a taken code (deleted entries included) is skipped, and the code never changes. Permissions `sh.discount_reference.view` / `.manage`, role template "Marketing"; every change is audited. |
| Custom discount (Phase 4b, built) | Requested Discount (General Patient; also used for VIPs since the Known Customer / VIP / Political Figure type was removed on 2026-12-08) takes a typed amount (`custom_discount_amount`) or percent (`custom_discount_rate_bp`); the quote returns both. It covers every exam and service line except those whose item override is 0 (not urgent delivery items or consumables). `ProportionalDiscountAllocator` shares it by line amount in whole taka, then the 10-taka floor runs. |
| Discount approval (Phase 4b, built) | Staff, Sister Concern, Vendor and Requested Discount save with the discount `pending`. The cash in-charge lists them (`GET /api/billing/discount-approvals`, `filter[status]` pending / approved / rejected) and approves as is, approves a changed amount or percent, or rejects with a remark. A larger amount is allowed only up to the due (`DISCOUNT_EXCEEDS_DUE`, with `max_amount`). The decision is final (`DISCOUNT_ALREADY_DECIDED`). `InvoiceDiscountRepricer` reprices the lines; whatever is not approved becomes due. Each approval has its own permission (`sh.billing.discount.approve.*`), checked in the bill's branch. Who decided, when and the remark are kept and audited. |
| Doctors (built) | `sh_doctors` (shared by all branches) each belong to a `sh_doctor_departments` row (`code`, `title`, two-letter `numbering_code`). The code is `D` + numbering code + a five-digit counter per department (`DMD00001`, Numbering sequence `sh.doctor`, scoped by department); a code already taken is skipped. A doctor missing from the search is added from the bill's Referral section ("Add Doctor": department, name, degree required; address, phone optional) with `POST /api/doctors`, allowed for `sh.doctor.create` or `sh.billing.create` (`DoctorPolicy`), and audited as `doctor.created`. Departments for the form: `GET /api/doctor-departments`. |
| Arithmetic (Phase 4, built) | `InvoiceCalculator`: each line's policy discount is rounded half up to the paisa. The payable is then **floored** to 10 taka on every bill. `RoundingDiscountAllocator` shares the cut-off among the exam lines in bill order, in whole taka with the remainder on the first lines (3 tk over 2 lines → 2 + 1), and the leftover paisa on the first line. Services take it only when the bill has no exam to discount; urgent delivery items and consumables never do. Each line keeps its share in `rounding_discount_amount` (part of its `discount_amount`), and its `discount_rate_bp` becomes the effective rate (25 % + 2 tk on 1,000 → 25.20 %). `sh_billing_discounts.amount` keeps the policy part only. |
| Delivery and urgent lines (Phase 4, built) | Each exam line has `delivery_status` (`normal` / `urgent`) and `delivery_at` = billing time + the exam's normal hours, or its urgent hours when urgent. The bill's `delivery_at` is the one typed, else the earliest exam line's; a line ready later shows its own (`shows_delivery_time`, printed as `(delivery time: 08/12/2026 8:00pm)`). Urgent lines must match the bill's one urgent delivery item (`URGENT_DELIVERY_MISMATCH` on save, a `warnings` entry on the quote). |
| Bill | `sh_billing` holds the invoice no, branch, patient type, subtotal, discount, amount, `paid_amount`, `delivery_at`, payment method and status, and an idempotency key. `sh_billing_items` holds kind, rate, discount (with its rounding share), net and delivery snapshots per line. `sh_billing_referrals` holds the referring doctor, the second doctor, self-referral, the remark and the staff reference (`referred_by_staff_id` → `users`). |
| Payments (Phase 5, built) | Cash or Online. Online bills are paid through EPRS (`PaymentGateway` → `EprsPaymentGateway`): the link is texted to the patient, Refresh Invoice asks EPRS, Resend Link reopens it, and `billing:sync-online-payments` records payments every minute. The cashier types the amount the link charges (`paid_amount` on the form, saved as `online_payable_amount` and sent to EPRS as `payable_amount` with `discount_pending_approval`); the rest stays due. An online bill prints once that amount is paid (`ONLINE_PAYMENT_INCOMPLETE` before). Saving goes to the bill page (no read-only form). An unpaid bill can be cancelled with a reason. One gateway transaction number per bill; no `sh_billing_payments` yet. |
| Module hooks | `InvoiceTestTypeHandler`: a module opens its own record from a saved bill with a process line of its test type (a Blood Bank process item opens a Blood Bank case). `InvoiceDirectory`: other modules read invoices through it. |
| Print | `InvoicePrintBuilder` prints an A5 Customer Copy, one Lab Copy (`Department: Pathology (Sample Collection)`) with every lab test, and one Non-Lab Copy per non-lab department (`Department: X-Ray (Room no.: 602)`, the branch room). Urgent delivery items and consumables print on the Customer Copy only. Lines show `(Urgent)` and their own delivery time when later than the bill's. The Customer Copy never says whether the discount waits for approval. The discount approvals list opens the Customer Copy alone (marked "Preview") from the invoice no. Prints and reprints are recorded through `PrintLogger`. |
| Catalog admin (built) | Diagnostic System > Configuration. **Exams** (the UI's name for test items; code and API say test items): `/api/catalog/test-items` list / show / add / edit, every kind, with the form's `department-options` and `container-options`. **Departments**: `/api/catalog/departments` list / add / edit. Permissions `sh.test_item.{view,create,update}` and `sh.department.{view,create,update}` (module Diagnostic System), role template "Catalog admin". No delete: deactivate instead. Codes never change; an item's kind never changes; a department's test type and kind are fixed once it has items, and a new name is copied to its items' `department_name`. Rules in `TestItemAttributes` / `DepartmentAttributes`. All audit-logged. |
| Not there yet | HN cards, corporate clients and packages, due collection, discount table admin, and department rooms admin. |

---

## 2. Patient types and discount policy

The patient type picked on the bill decides which discount policies are available and which extra inputs are required. The legacy dropdown (`docs/discount/patient-types.png`) has these types:

| Patient type | Extra input on the bill | Policies offered (from the 21.01.2025 policy, `docs/discount/discount-minarul.jpeg`) |
|---|---|---|
| General Patient | none | General 25% |
| HN Card Patient | **Card Number** (required) | the card's own configured rates |
| Staff/Family/Relatives | **Discount employee** (required, see §10) | Employee & Family · Employee Close Relatives · Employee Relatives (known person) |
| Corporate Patient | **Corporate ID** and **Patient ID** (required) | the company's contract rates (default 30% pathology / 20% imaging) |
| Director & Shareholder / Family / Relatives | [confirm] reference person | Director & Family · Shareholder & Family · Relative of Director & Shareholder |
| Doctors | [confirm] reference doctor | In-house Physician & Family · Outdoor Physician / Reporting Consultant / Intern Doctor with Family & CMCH students · Medical Students & Medical Staff with Family |
| Epic Sister Concern | [confirm] | Sister concern members & family |
| Epic Vendors & Service Provider | [confirm] | Vendors with family |

### 2.1 Discounts are per test group, not per bill

Every policy in the scans gives a **different rate per group of tests**, so one flat percentage per bill can't express them. Each billable item therefore belongs to a **discount class**, and a policy is a set of rates per class. A class the policy doesn't list gets 0%.

Discount classes, taken from the policy scans: `pathology_regular`, `pathology_special` (PCR and molecular biology, FNAC, histopathology, cytopathology, core/true-cut biopsy, and others defined per item by cost and uniqueness), `outsourcing`, `imaging` (all imaging except CT and MRI), `ct_mri`, `blood_bank`, `dental` [confirm], `vaccination` (pushing charge), `physiotherapy`, `day_care` (bed charge). Consumables and service items (needles, tubes, urgent delivery charges) are **not discountable** [confirm].

`ct_mri` is kept separate from `imaging` even though the 2025 policy has one "All Imaging" rate. The General policy in the instruction and the older 2018 policy (`docs/discount-p1.jpeg`) both treat CT and MRI separately. A policy that doesn't split them just sets the same rate on both classes.

### 2.2 Seeded policy rates (21.01.2025 policy)

PR = Pathology Regular, PS = Pathology Special, OS = Outsourcing, IMG = Imaging (CT/MRI as well unless noted), VAC = Vaccination pushing charge, PHY = Physiotherapy, DC = Day Care bed charge, BB = Blood Bank services. All values are %.

| Policy | PR | PS | OS | IMG | VAC | PHY | DC | BB |
|---|---|---|---|---|---|---|---|---|
| General (from instruction) | 25 | 25 | [confirm] | 25 | – | – | – | [confirm] |
| Director & Family | 100 | 100 | 100 | 100 | 100 | 100 | 100 | 100 |
| Shareholder & Family | 70 | 70 | 70 | 35 | – | – | – | – |
| Relative of Director & Shareholder | 40 | 25 | – | 25 | – | – | – | – |
| In-house Physician & Family | 60 | 35 | 30 | 35 | 100 | 30 | 20 | 20 |
| Outdoor Physician, Reporting Consultant, Intern Doctor & Family, CMCH students | 50 | 30 | 30 | 30 | 50 | 20 | 15 | 15 |
| Medical Students & Medical Staff with Family | 40 | 25 | 25 | 30 | 50 | 15 | 15 | 15 |
| EHCL Employee & Family | 65 | 35 | 30 | 35 | 50 | 30 | 25 | 20 |
| EHCL Employee Close Relatives | 40 | 25 | 25 | 30 | 50 | 15 | 20 | 15 |
| EHCL Employee Relatives (known person) | 30 | 25 | 25 | 25 | 50 | 15 | 10 | 10 |
| EHCL Sister Concern members & family | 55 | 30 | 25 | 30 | 50 | 15 | 15 | 15 |
| EHCL Vendors with family | 40 | 30 | 25 | 30 | 50 | 15 | 10 | 10 |
| Corporate default (from instruction) | 30 | 30 | 30 | 20 | – | – | – | – |

The policy defines these terms:

- **EHCL Family:** parents, spouse, parents-in-law and dependent children.
- **Family:** parents, spouse and dependent children.
- **Close Relative:** brother, sister, brother-in-law, sister-in-law, 1st cousin, and maternal or paternal uncle and aunt.
- **Relative:** friends and known persons.

The scan also has three rows with no rates. "Person under special consideration / dignitaries" is decided by the Chairman, MD, Director and DGM. "Corporate customers" and "concern doctors (thesis, study, research)" follow their contracts. The policy also says every discount needs prior approval from the DGM (Operations) or someone the Director (Operations) nominates. [confirm] whether the bill records that approver.

> **Conflict to resolve:** the instruction gives "Known person" as 35% pathology and 25% imaging. The 2025 scan gives 30 / 25 / 25. The older 2018 policy (`docs/discount-p1.jpeg`, `-p2.jpeg`) has different rates again, and splits CT/MRI. This brief treats the `docs/discount/` scan as current. [confirm]

### 2.3 HN Card

Cards are given to special persons. Every card has its **own** rates per discount class (Card A ≠ Card B). That's configuration data: a card master with `card_no`, holder, validity, active flag, and a rate set. Picking "HN Card Patient" makes **Card Number** required. The server checks that the card exists, is active and is within its validity, then applies the card's rates. [confirm] whether a card belongs to one person or can be used for anyone the holder brings.

### 2.4 Corporate (discount contract)

The company has a contract. Its employees and their families show an ID card and get the contract rates: by default 30% on all pathology and 20% on all imaging. Some companies have their own, higher rates. **Corporate ID** (which company) and **Patient ID** (the employee ID card number) are required. **A corporate discount bill can't be DUE**: the employee pays in full at the counter.

### 2.5 Corporate health packages (pre-paid by the company)

This is a separate corporate flow:

1. The company contracts a package, which is a group of tests.
2. The company sends the list of enrolled employees, and staff enter that list into the system.
3. At the counter, staff search by **phone number**, see the employee's enrolled package and click it.
4. The bill is generated with the package's tests, and the **company pays** (or has already paid).
5. An enrolled employee can **consume a package once**. The second attempt is refused.

The open points are the package price vs. the sum of its test rates, whether extra tests can go on the same bill, how the list is imported, and how the company settles. [confirm]

### 2.6 Staff & Family

Three policies: Family (self, spouse, children, parents, parents-in-law), Close relatives (cousin, uncle, aunt, sister, brother, brother-in-law, and so on) and Known person. The employee whose relationship gives the discount is required. See §10.

---

## 3. Test types and departments

There are five primary test types: **Lab (Pathology)**, **Non-Lab (Imaging)**, **Blood Bank**, **Dental** and **Outsourcing**. Every department belongs to one of them.

| Test type | Departments |
|---|---|
| Lab / Pathology | Biochemistry, Clinical Pathology, Haematology, Cyto-Pathology, Hormone, Microbiology, Molecular Biology, Serology, Outsourcing, Covid Lab, Covid Antigen Lab |
| Non-Lab / Imaging | Radiology, MRI, Audiometry, OPG, X-Ray, Dental X-Ray, CBCT, USG, CT Scan, ECG, EEG, Echo |
| Blood Bank | Blood Bank |
| Dental | [confirm: no departments listed] |
| Outsourcing | [confirm: "Outsourcing" is also listed as a Lab department] |

The current seed also has Histopathology, Immunology, Endoscopy and PFT, which aren't in this list. [confirm] whether to keep or drop them.

**Bill copies** (one print):

- **Customer Copy:** every line with prices, the totals and the payment.
- **One Lab Copy:** every Pathology item, under the heading `Department: Pathology (Sample Collection)`.
- **One Non-Lab Copy per non-lab department:** under the heading `Department: X-Ray (Room no.: 602)`, with the room from the branch's department rooms.

Example: 2 Microbiology, 1 Hormone, 2 X-Ray and 3 USG print as one Customer Copy, one Lab Copy (the 3 pathology items) and two Non-Lab Copies (X-Ray and USG). [confirm] which copy Blood Bank, Dental and Outsourcing items print on, and whether consumables appear on the Lab Copy.

The **test type** (above) is separate from the existing **item category** (`general` / `blood_bank`). The category says which module opens a record from the bill. The test type says how an item is grouped and printed.

---

## 4. Rounding after discount

The payable after discount is **floored** to the 10 taka below (1,963 → 1,960), not rounded up as it is today. The difference is **added to the discount of the bill's lines automatically**, so the line discounts always add up to the bill discount and no separate "rounding" amount stays on the bill. The rule for which lines receive the extra discount is still to come. [confirm]

---

## 5. Delivery time

- Each exam's turnaround is stored when the test is configured: normal delivery hours, plus urgent delivery hours for urgent lines [confirm whether it's hours from billing or fixed report times].
- Each line gets its own delivery time. The bill's **default delivery time is the earliest delivery time among its lines**. The user can change the bill's delivery time.
- A line whose delivery time is **later than the bill's** delivery time shows its own time after its title: `Test B (delivery time: 18/10/2026 8:00pm)`.
- When the user moves the bill's time to cover that line (same time or later), the suffix disappears: `Test B`.
- Example: Test A is ready at 4 pm and Test B at 8 pm. The bill defaults to 4 pm and Test B shows its 8 pm suffix. If the user sets the bill to 8 pm or later, the title becomes plain "Test B".

---

## 6. Delivery status and urgent delivery items

- Each exam line has a **Delivery status** of `NORMAL` (the default) or `URGENT`. Consumables and other non-test items have no delivery status.
- Special non-test items allow lines to be urgent. **At most one** of them can be on a bill:

| Item | Allows | Charge |
|---|---|---|
| D001 Urgent delivery | exactly 1 urgent line | 50 tk |
| D002 Urgent delivery | exactly 2 urgent lines | 100 tk |
| D010 Urgent delivery | 3 or more urgent lines (all, to be precise) | [confirm] |

- With no urgent delivery item on the bill, no line can be urgent.
- A mismatch is checked when the bill is submitted: the preview shows a warning, and saving is refused. Examples: D001 with 2 urgent lines, D002 with 1, D010 with 2, or an urgent line with no D item.
- [confirm] whether D001 means "exactly one" or "up to one". [confirm] whether D010 means "3 or more" or "every exam on the bill" (the instruction says both).

---

## 7. Vacuettes and needles (Add Vacuette)

The cashier adds the needles and tubes with **Add Vacuette**, worked out from each exam's collection settings (decided after the lab visit, 2026-12-06; the full rules are in `docs/exam-setup/README.md` §16):

- **Needle:** all pathology exams on a bill that need blood share **one needle**. A **special test** gets its own, and a **timed test** (drawn again e.g. 2 hours later) gets one per extra draw. Urine, stool and swab exams need none.
- **Butterfly needle:** replaces the normal needle for a patient **under 1 year**.
- **Tube / container:** exams of the **same department** with the **same tube type** share one tube. Different departments get separate tubes even of the same type. Some exams always get their own tube, and each extra draw of a timed test gets its own.
- **Print:** at the bottom of the Customer Copy only.
- **Add Vacuette** (next to Add test): puts the needle and tube lines on the bill, replacing any already there, so the total shows them before saving. Press it again after changing the tests.
- **Save:** checks the bill carries exactly the needles and tubes its tests need. If not, it asks to add the vacuette again and saves nothing; it never adds them itself.

They are never discounted. **Capture Prescription** (before Clear) photographs the prescription with the webcam, 1 to 5 photos. Every bill needs at least one: they are posted with the bill as `documents[]` (multipart), kept on the `files` disk under `prescription/{Y}/{m}/{d}/{invoice no in lowercase}/{time}-{hash}.{ext}`, recorded in `sh_files` and linked in order through `sh_billing_documents`.

---

## 8. Payment methods

There are two methods: **Cash** and **Online Payment**. The transaction number is stored in its own field, not in the remarks as the old system did.

| | Cash | Online Payment |
|---|---|---|
| Save button | **Save & Print** | **Save & Generate Invoice** |
| On save | Saves the bill with the amount collected, then prints. DUE is allowed. | Saves the bill with nothing paid and shows the invoice no at the top of the form. The form becomes read-only. |
| After save | — | Buttons become **Print Invoice** + **Refresh**. The patient pays later using the invoice number, and the payment status updates in the background. |
| Print | Always | Only when the bill is fully paid. Otherwise the user sees a message ("payment not received"). |

Only Cash supports printing a DUE bill. Corporate discount bills can't be DUE with either method. Open points: the payment provider and how it reports payments (callback/webhook, polling, or a manual entry from the accounts statement), part payments online, and what happens to an online invoice that's never paid. [confirm]

---

## 9. Staff / employee reference (marketing)

This is already stored (`sh_billing_referrals.referred_by_staff_id`). It records which employee referred the patient, so reports can count the patients each employee brings in. It stays as it is.

## 10. Discount reference employee

Superseded by Phase 4b (2026-12-05): Staff discounts take an Employee Code: the employee id of an active staff account, kept with its name on `sh_billing_discounts`; no `users` reference is stored. The original note follows.

This is a second staff field, separate from §9. It depends on the patient type: it names the employee whose relationship gives the patient the discount (staff self, family, close relative or known person). It's stored so a report can show how much discount each employee's referrals use up. It's required for Staff/Family/Relatives. [confirm] whether Director/Shareholder and Doctor types need a similar reference (a director, shareholder or doctor instead of an employee), and whether the 2018 rule "the concerned employee is liable for any due" still applies.

---

## 11. Exam / test setup (billing scope only)

The full exam setup (sample, container, analyzer, attributes, reference ranges, templates) comes with the Pathology module. Billing needs only this part of the legacy *Exam Detail* form (`docs/exam-setup/exam-add-form.png`):

| Group | Fields |
|---|---|
| Identity | Exam No (code), Exam Name, Short Name, Department (→ test type), Item kind (exam / consumable / urgent delivery item / other service), Active |
| Pricing | Rate, Old Rate (optional, reference only), VAT (optional, stored only), discount class, Discount Applicable |
| Turnaround | Normal Delivery (hours), Urgent Delivery (hours) |
| Eligibility | Exam by Gender |
| Collection (billing side) | Container item, collected individually, needle (none / shared / separate), number of collections |
| Consumable item only | Role: container, needle or child (butterfly) needle |
| Urgent delivery item only | How many urgent lines it allows (min/max) |

Department setup (name, test type, room per branch) and the consumable and urgent delivery item master data are part of this scope. The legacy Stat/Urgent/IPD fees (amount and %), Stat Delivery (hours) and HS code are ignored (decided 2026-12-06). Packages-in-exam-table, calibration and stock flags are out of scope for now. The field-by-field mapping is in `docs/exam-setup/README.md` §16.3.

---

## 12. Scope boundaries

**In scope:** everything in §2–§11, the configuration screens/APIs they need (patient types, policies, HN cards, corporate clients, packages and enrollments, test items, departments), the bill print changes, audit on every config change, and the reports listed in the plan.

**Not in scope (unless confirmed):** pathology lab setup (samples, analyzers, results), accounts/ledger posting, corporate invoicing and settlement beyond recording who pays, refunds and cancellation workflows, due collection on an existing bill, and IPD billing. Due collection and cancellation are proposed as a later phase in `plan.md`. [confirm]

---

## 13. Open questions

1. **Rounding distribution** (answered 2026-12-05, see `plan.md`): which line(s) get the extra discount from flooring (largest line, proportional, last line)? Does it apply to lines that can't be discounted, or when the bill has no discount at all?
2. **Policy source:** is the 21.01.2025 scan (`docs/discount/`) the current policy, with the 2018 one superseded? And Known person: 35/25 (instruction) or 30/25/25 (scan)?
3. **General policy:** does the 25% also apply to outsourcing, Blood Bank, dental and the other classes?
4. **Item discount limits:** keep the per-item "Discount Applicable" and "Maximum Discount %" from the legacy form? These would replace today's per-item override.
5. **Approval:** should the bill record who approved a non-general discount (DGM / Director Operations), and "special consideration" discounts entered by hand?
6. **HN card:** tied to one person or transferable? Does it have a validity period? Is there a usage limit?
7. **Corporate discount:** is "Corporate ID" the company code, with "Patient ID" the employee card number? Are dependants entered under the employee's ID?
8. **Corporate packages:** how is the package priced on the bill? Can extra tests be added on the same bill? How is the list imported (CSV upload, Excel, typed in)? How does the company pay (pre-paid, monthly invoice)? Is the roster matched only by phone?
9. **Test types:** Dental departments? Is Outsourcing a test type or a Lab department? Which copy do Blood Bank, Dental and Outsourcing print on?
10. **Delivery time** (answered 2026-12-05, see `plan.md`): hours after billing, or fixed report times (e.g. the same day at 8 pm when billed before 2 pm)? Do urgent lines use the urgent hours? Can the bill's time be set earlier than its earliest line?
11. **Urgent items** (answered 2026-12-05, see `plan.md`): the D010 charge; "exactly" vs. "up to" for D001; are the D items discountable?
12. **Consumables** (answered 2026-12-05, see `plan.md`): discountable? Removable? Printed on the Lab Copy?
13. **Online payment:** which provider (bKash / Nagad / SSLCommerz / bank), and how does it report payments? Are part payments allowed? Does an unpaid invoice expire or get cancelled? Should a Blood Bank case open before the bill is paid?
14. **Reference person** for the Director/Shareholder, Doctor, Sister concern and Vendor types: what is recorded?
15. **Departments not in the list** (Histopathology, Immunology, Endoscopy, PFT): keep or drop?
