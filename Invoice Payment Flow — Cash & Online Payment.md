# Invoice Payment Flow — Cash & Online Payment

Nov 30, 2026 · @Kaiser Hamid

## Background

The legacy system had no payment method on the invoice. Staff typed the online transaction number into the Remarks field, so nobody could verify, track or report on online payments.

The new flow makes payment method a first-class field. Online invoices carry a payment link and a status that the system verifies against the gateway. Which action buttons appear on the invoice (bill) page follows from that status.

## Payment methods

The invoice form offers two payment methods as radio buttons styled like custom checkboxes:

| Method | Default | Due print allowed | Primary action |
| --- | --- | --- | --- |
| Cash | Yes | Yes | Save & Print |
| Online Payment | No | No | Save Invoice |

- The form opens with **Cash** selected.
- The method can be changed only on New Bill Entry, before saving. Every save (Cash or Online) moves on to the saved invoice's page, `/billing/invoices/{id}`, which is read-only. The form resets empty for the next bill.

## Invoice states and buttons

The invoice state decides which buttons are shown. A button is never renamed in place; a state change swaps the set. Buttons are disabled only for temporary conditions such as a request in flight or a refresh cooldown.

&#91;embedded content: invoice states · 7 states, buttons shown in each\]

Resend Link returns an expired invoice to Awaiting payment, and a partially paid invoice moves to Paid once the rest arrives.

## Cash flow

One click saves and prints the invoice. This is the only flow that can print a bill with a due amount.

1. User fills the form. Payment method stays **Cash**.
2. User clicks **Save & Print**.
3. Backend saves the bill, generates the invoice number and records the cash received (full or partial).
4. The invoice prints, including any due amount, and the user is taken to the invoice page.

## Online payment flow

The invoice is saved first and printed only after the gateway confirms full payment.

1. User switches the payment method to **Online Payment**. **Save & Print** is replaced by **Save Invoice**.
2. User clicks **Save Invoice**. The backend saves the bill and generates the invoice number. Status becomes **Awaiting payment**. In the background, the `payments` queue registers the bill with the gateway (EPRS), and the payment link it returns is texted to the patient on the `sms` queue.
3. The frontend takes the user to the invoice page, `/billing/invoices/{id}`, and resets New Bill Entry. The invoice page shows the invoice number, the payment method and status badges, and the **Refresh Invoice** and **Resend Link** buttons. The URL holds the invoice id, so the page survives a reload.
4. The patient pays through the link. The gateway webhook updates the payment status in the background.
5. The invoice page checks the status by auto-polling, or when the user clicks **Refresh Invoice**.
6. When the status is **Paid**, **Refresh Invoice** and **Resend Link** are hidden. A green **Paid** badge and the **Print Invoice** button appear.
7. User clicks **Print Invoice**. Nothing is saved; the backend confirms full payment and returns the printable invoice. If the payment is not complete, the user sees a message instead.

## Refresh behavior

After an unpaid result, **Refresh Invoice** goes on a progressive cooldown, so the counter stays fast while spam clicks are blocked.

| Unpaid refresh | Cooldown |
| --- | --- |
| 1st | 10 s |
| 2nd | 20 s |
| 3rd and later | 30 s (cap) |

- During cooldown the button is disabled and shows the countdown, e.g. **Refresh (8s)**.
- An unpaid result shows: *"Payment not received yet. Refresh again once the patient completes the payment."*
- Refresh does not only re-read the database. The backend queries the gateway's status API, updates the record, then returns it. This covers a missed or delayed webhook.
- While the invoice is awaiting payment, the invoice page also re-reads it every 12 s. The Refresh button is the manual fallback.
- **Finding unpaid online invoices:** the invoice list's **Payment status** filter (e.g. *Awaiting payment*) lists every online invoice still waiting for its money.
- The backend rate-limits the refresh endpoint (e.g. `throttle:6,1`, 6 requests per user per minute), because a page reload resets the frontend cooldown.

## Business rules and edge cases

- **Due print:** only Cash invoices can print with a due amount. Online invoices print only when fully paid.
- **Partial or mismatched payment:** if the gateway reports less than the bill, status becomes **Partially paid** and print stays blocked. The message names both amounts: *"৳X paid, ৳Y due. Online invoices cannot be printed with a due amount."*
- **Patient wants to pay cash instead:** an awaiting invoice offers **Collect as Cash** (permission-gated). It invalidates the payment link, records the cash payment and moves the invoice into the Cash rules.
- **Link expired or SMS failed:** status becomes **Link expired**. **Resend Link** sends a fresh link by SMS.
- **Double click on Save:** must not create two invoices or send two SMS (see idempotency below).

## Implementation notes

- **Backend decides the buttons.** The invoice API returns `status` and `allowed_actions` (e.g. `['refresh', 'resend_link']`). The Next.js invoice page only renders them, so rules like "due print is Cash only" live in Laravel alone.
- **Each button has its own handler.** Buttons are never renamed in place; a state change swaps which buttons are rendered.
- **Disable only for temporary conditions:** an API call in flight, or a refresh cooldown.
- **Idempotency on save:** disable the button while saving, and send a UUID idempotency key with the form so the backend ignores a duplicate submit.
- **Server-side print check:** `/invoices/{id}/print` re-checks that an online invoice is fully paid and returns 422 with the message if not. The frontend guard is never trusted on its own.
- **Read-only after save:** a saved invoice is never shown in the entry form. The save moves on to `/billing/invoices/{id}`, a read-only view that survives a reload. New Bill Entry starts empty again with a new idempotency key. (Decided 30 Nov 2026, replacing the earlier design where the form itself turned read-only, because an awaiting invoice was lost on page reload.)
