# Invoice Payment Flow — Cash & Online Payment

Nov 30, 2026 · @Kaiser Hamid

## Background

The legacy system had no payment method on the invoice. Staff typed the online transaction number into the Remarks field, so nobody could verify, track or report on online payments.

The new flow makes payment method a first-class field. Online invoices carry a payment link and a status that the system verifies against the gateway. Which action buttons appear on the invoice form follows from that status.

## Payment methods

The invoice form offers two payment methods as radio buttons styled like custom checkboxes:

| Method | Default | Due print allowed | Primary action |
| --- | --- | --- | --- |
| Cash | Yes | Yes | Save & Print |
| Online Payment | No | No | Save Invoice |

- The form opens with **Cash** selected.
- The method can be changed only while the invoice is a draft. Once saved, the radios are locked along with the rest of the form.

## Invoice states and buttons

The invoice state decides which buttons are shown. A button is never renamed in place; a state change swaps the set. Buttons are disabled only for temporary conditions such as a request in flight or a refresh cooldown.

&#91;embedded content: invoice states · 7 states, buttons shown in each\]

Resend Link returns an expired invoice to Awaiting payment, and a partially paid invoice moves to Paid once the rest arrives.

## Cash flow

One click saves and prints the invoice. This is the only flow that can print a bill with a due amount.

1. User fills the form. Payment method stays **Cash**.
2. User clicks **Save & Print**.
3. Backend saves the bill, generates the invoice number and records the cash received (full or partial).
4. The invoice prints, including any due amount.

## Online payment flow

The invoice is saved first and printed only after the gateway confirms full payment.

1. User switches the payment method to **Online Payment**. **Save & Print** is replaced by **Save Invoice**.
2. User clicks **Save Invoice**. The backend saves the bill, generates the invoice number and sends the patient an SMS with a payment link. Status becomes **Awaiting payment**.
3. The frontend shows the invoice number at the top of the form and makes the whole form read-only. **Save Invoice** is replaced by **Refresh Invoice** and **Resend Link**.
4. The patient pays through the link. The gateway webhook updates the payment status in the background.
5. The form checks the status by auto-polling, or when the user clicks **Refresh Invoice**.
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
- While the invoice is awaiting payment, the form also auto-polls every 10–15 s. The Refresh button is the manual fallback.
- The backend rate-limits the refresh endpoint (e.g. `throttle:6,1`, 6 requests per user per minute), because a page reload resets the frontend cooldown.

## Business rules and edge cases

- **Due print:** only Cash invoices can print with a due amount. Online invoices print only when fully paid.
- **Partial or mismatched payment:** if the gateway reports less than the bill, status becomes **Partially paid** and print stays blocked. The message names both amounts: *"৳X paid, ৳Y due. Online invoices cannot be printed with a due amount."*
- **Patient wants to pay cash instead:** an awaiting invoice offers **Collect as Cash** (permission-gated). It invalidates the payment link, records the cash payment and moves the invoice into the Cash rules.
- **Link expired or SMS failed:** status becomes **Link expired**. **Resend Link** sends a fresh link by SMS.
- **Double click on Save:** must not create two invoices or send two SMS (see idempotency below).

## Implementation notes

- **Backend decides the buttons.** The invoice API returns `status` and `allowed_actions` (e.g. `['refresh', 'resend_link']`). The Next.js form only renders them, so rules like "due print is Cash only" live in Laravel alone.
- **Each button has its own handler.** Buttons are never renamed in place; a state change swaps which buttons are rendered.
- **Disable only for temporary conditions:** an API call in flight, or a refresh cooldown.
- **Idempotency on save:** disable the button while saving, and send a UUID idempotency key with the form so the backend ignores a duplicate submit.
- **Server-side print check:** `/invoices/{id}/print` re-checks that an online invoice is fully paid and returns 422 with the message if not. The frontend guard is never trusted on its own.
- **Read-only after save:** every field, including the payment method radios, is locked once the invoice has a number.
