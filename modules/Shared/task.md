# Task: Phase 4 — bill lines (rounding, delivery, urgent, print)

Source: `brief.md` §4–§6 and §3 (print), `plan.md` Phase 4. Consumables per exam (brief §7) are not part of this
task: the user builds them later ("Next: consumables per exam" in `plan.md`). The previous task (EPRS online
payments, all done) is in git history. Work top to bottom; tick each task when done. Dev DB: migrations are edited in
place and checked with `php artisan migrate:fresh --seed`.

## Rules (answered 2026-12-05)

| Question | Rule | Where it lives |
|---|---|---|
| Q1 Rounding | Floor the bill total to 10 taka on every bill, with or without a discount. Share the cut-off equally among the test (exam) lines in bill order, in whole taka, the first lines taking the remainder (3 tk over 2 lines → 2 + 1); the leftover paisa stay in the first line's discount. The urgent delivery ("D") items and services take none. A line never drops below 0 net (the rest passes to the next line); a bill with no exam line shares it among its service lines. Each line's discount % is recalculated from its new discount amount. The server always recalculates. | `RoundingDiscountAllocator` |
| Q10 Delivery | Each exam holds normal and urgent delivery hours; an urgent line uses its urgent hours. The bill's delivery time defaults to the earliest exam line time. A line later than the bill shows its own delivery date; once the user sets the bill's time at or after every line's, none shows. | `LineDeliveryTime`, item hours |
| Q11 Urgent items | D001 = exactly 1 urgent line (50 tk), D002 = exactly 2 (100 tk), D010 = 3 or more (150 tk). D items are not discountable. | seed rows (`urgent_min_lines`/`urgent_max_lines`, `rate`) |
| Lab Copy room (default) | The heading drops the room (`Department: Pathology (Sample Collection)`), as the brief shows. | `InvoicePrintBuilder` |

## Decisions

- D items need a department (`department_id` is required): new department `SERV` (Service Charges), test type Lab,
  kind `charge`, so it never opens a module record. Which copy a line prints on is decided by its item kind, not its
  test type.
- Blood Bank items become kind `service`: no delivery time or status, no rounding share unless the bill has no exam
  line, printed as today.
- Line kind is snapshotted on `sh_billing_items` (`item_kind`) like `test_type`, so a later catalog change never
  alters a printed bill.
- `rounding_amount` leaves the bill, the API and the print. `OnlinePaymentRequestBuilder` sends `rounding_amount: 0`
  to EPRS, so EPRS is unchanged.
- The quote takes the same `delivery_at` and per-line `delivery_status` as save, and returns warnings instead of
  throwing, so the form can show the mismatch before saving.

## Tasks

### A. Catalog fields (TestCatalog)

- [x] 1. Enum `TestItemKind` (`exam`, `consumable`, `urgent_delivery`, `service`) in `TestCatalog/Enums`
      (`consumable` is used once consumables per exam are built).
- [x] 2. `sh_test_items` (edit the create migration): `short_name`, `kind` (default `exam`), `normal_delivery_hours`,
      `urgent_delivery_hours` (nullable smallint), `gender` (nullable, `Gender` enum), `urgent_min_lines`,
      `urgent_max_lines` (nullable). Model casts and fillable; factory states `urgentDelivery(min, max)` and
      `service()`.
- [x] 3. Seeds: department `SERV` in `DepartmentSeeder`; a new `UrgentDeliveryItemSeeder` with `D001` (1–1, 50 tk),
      `D002` (2–2, 100 tk), `D010` (3–null, 150 tk), no discount group, `discount_rate_bp` 0. `TestItemSeeder`: normal
      and urgent delivery hours per department. `BloodBankTestItemSeeder` and the additional donor charge
      migration: kind `service`. Wire into `DatabaseSeeder`.
- [x] 4. `TestItemResource` adds `kind`, `short_name`, `normal_delivery_hours`, `urgent_delivery_hours`,
      `urgent_min_lines`, `urgent_max_lines`.

### B. Bill line schema (Billing)

- [x] 5. `DeliveryStatus` enum (`normal`, `urgent`) in `Billing/Enums`.
- [x] 6. `sh_billing_items` (edit the migration): `item_kind`, `delivery_status` (nullable), `delivery_at`
      (nullable, timestampTz), `rounding_discount_amount` (default 0). `sh_billing`: drop `rounding_amount`. Model
      casts; `BillingItemFactory` and `BillingFactory` updated.

### C. Pricing

- [x] 7. `InvoiceItemData`: `delivery_status` (`DeliveryStatus`, default `normal`). `QuoteInvoiceData`: optional
      `delivery_at`. `CreateInvoiceData`: `delivery_at` becomes optional (today or later).
- [x] 8. `InvoicePricer`:
      - refuse `urgent` on a non-exam line (`items.N.delivery_status`) and an urgent delivery item with quantity > 1;
      - time each exam line (`LineDeliveryTime` service, from a given "billed at"): normal hours, or urgent hours
        when urgent (normal hours when the exam has none);
      - check the urgent rule (`UrgentDeliveryRule` service → null or the mismatch reason);
      - return all of it on `PricedInvoice`: lines with kind, status and `delivery_at`; `defaultDeliveryAt` (earliest
        exam line); `warnings`.
- [x] 9. `InvoiceCalculator`: floor the payable to 10 taka on every bill; `RoundingDiscountAllocator` shares the
      cut-off as in Q1 above. `PricedLine` gets `roundingDiscountAmount`; its `discountAmount` includes it and its
      `discountRateBp` becomes the effective rate (discount ÷ amount, half up to the basis point). `InvoiceTotals`
      drops `roundingAmount`. `BillLineInput` carries the item kind.
- [x] 10. `UrgentDeliveryMismatch` domain exception (422, `URGENT_DELIVERY_MISMATCH`, message names the D item and
      the urgent line count).

### D. Save and API

- [x] 11. `CreateInvoice`: throw `UrgentDeliveryMismatch` when the pricer reports one; save the new line fields;
      bill `delivery_at` = the sent time, else the earliest exam line time, else a validation error on
      `delivery_at`; `sh_billing_discounts.amount` = policy part only (line discounts minus rounding); audit the new
      fields.
- [x] 12. `InvoiceQuoteResource`: drop `rounding_amount`; add `delivery_at` (sent or default), `warnings`, and per
      line `kind`, `delivery_status`, `delivery_at`, `shows_delivery_time`, `rounding_discount_amount`.
      `InvoiceItemResource` and `InvoiceResource` likewise (without `warnings`).
- [x] 13. `OnlinePaymentRequestBuilder`: `roundingAmount: 0`; check `EprsPaymentGatewayTest` still passes.

### E. Print

- [x] 14. `InvoicePrintBuilder` + `invoice.blade.php`: headings `Department: Pathology (Sample Collection)` and
      `Department: X-Ray (Room no.: 602)`; `(delivery time: 18/10/2026 8:00pm)` after a line later than the bill;
      `(Urgent)` after an urgent line; the D item on the Customer Copy only; Rounding row removed.

### F. Tests, checks, docs

- [x] 15. Tests (only the rules):
      - `InvoiceCalculatorTest`: floor with and without a policy; 3 tk over 2 exam lines → 2 + 1; paisa in the first
        line's discount; D items and services take none (services only when there is no exam line); spill past a
        line at 0 net; the recalculated discount %; no rounding on a round figure; line discounts sum to the bill
        discount. Replace the round-up cases.
      - `CreateInvoiceTest` / quote: line times; urgent hours on an urgent line; the bill default is the earliest exam
        line; `shows_delivery_time` only for a line later than the bill, gone once the bill's time covers it; the
        brief §6 mismatch cases (quote warns, save refuses with `URGENT_DELIVERY_MISMATCH`); update the
        `rounding_amount` assertion.
      - `PrintInvoiceTest`: the delivery suffix only for a line later than the bill.
- [x] 16. Pint, Larastan, `migrate:fresh --seed`, the billing and Blood Bank tests.
- [x] 17. Docs: `brief.md` §1 "as built" (also mark payments as built), `plan.md` status, `README.md` if the API
      section lists billing fields.

## Frontend impact (separate repo, after the backend)

- Bill form: a Normal/Urgent switch per exam line; the bill's delivery time prefilled from the quote, with the
  per-line delivery date from `shows_delivery_time`; the quote's `warnings` shown above Save.
- Totals: the Rounding row goes; `discount_amount` now includes the rounding, and each line's discount % comes from
  the quote (e.g. 25.20%). If the form calculates for instant display, it must follow the same rule, but it shows
  the quote's figures; nothing it calculates is sent.

## Not in scope (ask first)

- Consumables per exam (the user builds them next), catalog admin screens/APIs (Phase 2), the per-item "Maximum
  Discount %" (Q4), `Exam by Gender` checks on the bill.
