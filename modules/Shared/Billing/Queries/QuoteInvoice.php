<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Data\QuoteInvoiceData;
use Modules\Shared\Billing\Exceptions\DiscountPolicyNotAllowed;
use Modules\Shared\Billing\Exceptions\PatientTypeInactive;
use Modules\Shared\Billing\Services\InvoicePricer;

/**
 * Prices a bill without saving it, with the same rules as saving, so the form never computes money itself. An urgent
 * delivery mismatch is returned as a warning here; saving refuses it.
 */
final class QuoteInvoice
{
    public function __construct(private readonly InvoicePricer $pricer) {}

    /**
     * @throws PatientTypeInactive
     * @throws DiscountPolicyNotAllowed
     * @throws ValidationException
     */
    public function get(QuoteInvoiceData $data): PricedInvoice
    {
        return $this->pricer->price(
            $data->items,
            $data->patientType,
            $data->discountPolicyId,
            $data->deliveryAt,
            $data->customDiscountAmount,
            $data->customDiscountRateBp,
        );
    }
}
