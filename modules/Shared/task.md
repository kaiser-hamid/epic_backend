# Task: connect LIS online payments to EPRS

Source: the LIS ↔ EPRS reference (EPRS code is the source of truth). EPRS changes are limited to the payment updates
(task 10, tracked in EPRS's `plan.md`, Phase 5b). Work top to bottom; tick each task when done.

## Decisions

- `PaymentGateway` stays the one contract for the relay; `EprsPaymentGateway` replaces `PlaceholderPaymentGateway`.
- The gateway gets the full bill snapshot (`OnlinePaymentRequest`), built only from the saved bill by
  `OnlinePaymentRequestBuilder`, so a resend sends identical values (age as of `billed_at`, lines in id order).
- LIS texts the link itself (`SmsSender` contract, log-only for now) from a queued listener on `sms`.
- Only online bills ever reach EPRS: a cash bill is saved, paid and printed without any EPRS call, and EPRS holds
  only bills waiting for online payment.
- The bill form does not poll. The user clicks Refresh Invoice, which asks EPRS (`verify`) and returns the updated
  bill.
- The 1-minute sync stays: later, patients pay a bill's due online from home, with no executive to click Refresh.
  EPRS keeps `lis_sync_status` (`pending` from payment, `synced` once LIS confirms). The sync takes the pending
  payments (`POST /invoices/payment-updates`, 100 per page, oldest first), records them, then confirms the ones
  handled (`POST /invoices/payment-updates/confirm`). Payments only: link expiry reaches LIS through Refresh.
- One recording Action (`RecordGatewayPayment`) maps EPRS → `PaymentStatus` for Refresh and the sync:
  paid → `Paid`; unpaid + link expired (and nothing in progress) or unknown at EPRS → `LinkExpired`; unpaid + link
  active → `AwaitingPayment`; link disabled → left alone. The paid amount never goes down.
- Errors: connection/timeout, `GATEWAY_UNAVAILABLE`, `TOO_MANY_REQUESTS`, `SERVER_ERROR` → `PaymentGatewayUnavailable`
  (temporary); `PAYMENT_IN_PROGRESS` → `OnlinePaymentInProgress` (409); anything else → `PaymentGatewayRejected`
  (502, reported, not retried by the queued send).
- Bills not yet registered (`gateway_reference` null) are not refreshed, so a queued first send is not marked
  expired.
- Known limit: renaming the branch or the referring doctor after a bill was registered makes a later Resend Link
  return `INVOICE_CONFLICT` (EPRS compares the snapshot).

## Tasks

- [x] 1. Config: `services.eprs` (`base_url`, `shared_secret`, `timeout`), `.env.example`, local `.env` (secret copied
      from EPRS's `LIS_SHARED_SECRET`).
- [x] 2. Contract and data: `PaymentGateway` (`requestPayment`, `verifyPayment`, `paymentUpdates`,
      `confirmPaymentUpdates`); `OnlinePaymentRequest` snapshot with `PaymentPatient` and `PaymentLine`;
      `PaymentLinkStatus` enum; `GatewayPayment` and `PaymentLink` carry the link status; `PaymentUpdates`;
      `PatientMaster::ageLabelOn()`; `OnlinePaymentRequestBuilder` replaces `Billing::onlinePaymentRequest()`.
- [x] 3. EPRS client: `EprsRequestSigner`, `EprsPaymentGateway` (signed JSON bytes, error mapping, refund-required
      attempts logged), exceptions `PaymentGatewayRejected` and `OnlinePaymentInProgress`; bind it, delete the
      placeholder.
- [x] 4. Recording: `RecordGatewayPayment`; `RefreshInvoicePayment` uses `verifyPayment`; the queued first send
      fails at once on a rejection (link marked expired).
- [x] 5. SMS: `Notification/Contracts/SmsSender` + `LogSmsSender`; event `PaymentLinkOpened`; listener
      `TextPaymentLinkToPatient` (queue `sms`); `SendPaymentLink` raises it when the link is active.
- [x] 6. ~~Form auto-poll~~ dropped: Refresh Invoice is the only on-demand check.
- [x] 7. 1-minute sync: `SyncOnlinePayments` takes EPRS's pending payments page by page (at most 10 pages a run),
      records them and confirms the ones handled; a bill busy with Refresh or Resend Link is left unconfirmed and
      ends the run; an invoice LIS does not know is logged and confirmed. `billing:sync-online-payments`, scheduled
      `everyMinute()->withoutOverlapping()->onOneServer()`.
- [x] 8. Tests (`Http::fake()`, no running EPRS): signature vectors; register payload + headers + `data.id` →
      `gateway_reference`; identical payload on resend; verify maps paid / awaiting / expired; error codes →
      temporary vs rejected; link is texted; a cash bill never calls EPRS; the sync records and confirms page by page
      (bills already paid and unknown invoices confirmed too) and leaves a busy bill unconfirmed. Update
      `OnlinePaymentTest`.
- [x] 9. Pint, Larastan, affected tests.
- [x] 10. EPRS: `invoices.lis_sync_status` / `lis_synced_at` (edited into the create migration), set `pending` when
      paid; `payment-updates` and `payment-updates/confirm` endpoints; stale-payment re-check shared with the batch
      status. Tests run; dev database rebuilt (`migrate:fresh`).
- [x] 11. Cancel Invoice (`POST /api/billing/invoices/{billing}/cancel`, permission `sh.billing.cancel`, limiter
      `billing-cancel`): reason required; only an active bill with nothing paid (`INVOICE_HAS_PAYMENT`) that opened
      no module record (`INVOICE_OPENED_RECORD`). An online bill's link is closed at EPRS first (`disable-link`);
      EPRS `INVOICE_ALREADY_PAID` records the payment and refuses the cancel. Runs under `billing:{id}:gateway`;
      audited `billing.invoice_cancelled`; `cancellation` block on the bill. Frontend: Cancel Invoice button with
      a reason dialog, cancellation shown on the bill page, detail polling removed.

## Not in scope (ask first)

- Collect as Cash on an online bill (a separate menu: take the cash, mark the bill paid, close the EPRS link).
- Refunds, and cancelling a bill with money paid on it or with a Blood Bank case.
- Remote due payments: out of scope for now, built later (EPRS charges the full total today; paying only a due
  needs EPRS to register the due amount).
