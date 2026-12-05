<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;

/**
 * A read-only snapshot of a saved online bill for the payment relay, which shows it to the patient and charges
 * `totalAmount` (the payable). Built only from the saved bill (see OnlinePaymentRequestBuilder), so sending it
 * again sends the same values. Money is integer paisa: `subtotalAmount` − `discountAmount` + `roundingAmount` =
 * `totalAmount`. `roundingAmount` is always 0: the bill floors its payable into the line discounts, so `discountAmount`
 * includes the rounding. `lines` keep the bill's line order. `payableAmount` is what the link charges (the paid
 * amount the cashier typed; the rest of `totalAmount` is due or a pending discount), and `discountPendingApproval`
 * tells EPRS to label the discount "Discount (Pending Approval)".
 */
final readonly class OnlinePaymentRequest
{
    /**
     * @param  list<PaymentLine>  $lines
     */
    public function __construct(
        public int $billingId,
        public string $invoiceNo,
        public CarbonImmutable $billedAt,
        public ?string $branchName,
        public PaymentPatient $patient,
        public ?string $referredBy,
        public array $lines,
        public int $subtotalAmount,
        public int $discountAmount,
        public ?string $discountLabel,
        public int $roundingAmount,
        public int $totalAmount,
        public int $payableAmount,
        public bool $discountPendingApproval,
    ) {}
}
