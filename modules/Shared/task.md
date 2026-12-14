# Task: Money Receipt

Source: `plan.md` Phase 3, `brief.md` §3.12, built 2026-12-14. The previous task (Patient Demography Modification, done) is in git history (`git show e86827c:modules/Shared/task.md`). **All done 2026-12-14.**

## Rules

| Topic | Rule |
|---|---|
| Page | The invoice list is the Money Receipt: Billing > Reports > Money Receipt, still at `/billing/invoices`. No new page. |
| Copies | `GET billing/invoices/{id}/copies`: the copies the bill prints, in print order, each with a key (`customer`, `lab`, `department:{id}`), title, department (with room) and tests. Print and preview take `copies[]` and render only those; a key not on the bill is refused (422 on `copies`). Without `copies`, every copy prints, as before. |
| Select copies | Row menu and bill page header: a dialog listing the copies with Select all; Show previews the chosen copies (nothing logged); Print (print permission, printable bill) logs the bill print as usual, asking for a reason on a reprint. |
| Reprints | The bill page shows the payment history (Reprint of each payment's receipt: print permission, or Due Collection / Refund permission for that kind) and the change history (Reprint of each Exam Add's and Post Order Discount's copy: print permission, or the permission for that change). Each reprint asks for a reason after its first print. |
| Filters | Invoice no, patient search, test type, payment status, plus status, billed from / to, and balance: Has due (`filter[has_due]`, an active bill not fully paid) or Has refund due (`filter[has_refund_due]`, paid on a cancelled bill or paid past the payable). All kept in the URL. |

## Tasks

- [x] 1. `InvoicePrintBuilder`: copy keys, `availableCopies()`, `ensureCopies()`, `only`; `InvoiceCopiesData`; `ListInvoiceCopies` + `InvoiceCopyResource` + `GET invoices/{id}/copies`; print and preview take `copies[]`; `show` returns the bill with its history.
- [x] 2. `ListInvoices`: `has_due`, `has_refund_due`.
- [x] 3. `MoneyReceiptTest`: copies listed and chosen copies printed / previewed, unknown copy refused; bill page payments and changes; due / refund due filters.
- [x] 4. Frontend: nav Reports > Money Receipt; `InvoiceCopiesDialog`; `useInvoicePrinting` takes copies; `ReprintButton`; payment and change history with reprints on the bill page; status, date and balance filters.