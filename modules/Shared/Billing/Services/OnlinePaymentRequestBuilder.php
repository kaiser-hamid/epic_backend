<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Shared\Billing\Data\OnlinePaymentRequest;
use Modules\Shared\Billing\Data\PaymentLine;
use Modules\Shared\Billing\Data\PaymentPatient;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * Builds what the payment relay is told about a saved bill whose due is paid online, only from what the bill saved,
 * so the same bill gives the same snapshot (the relay refuses a changed one) until its due changes: the age is the
 * patient's age on the bill's date, lines keep the order they were saved in, and test items and doctors removed since
 * still count. Kept for online due payments; nothing registers a bill with the relay yet.
 */
final class OnlinePaymentRequestBuilder
{
    public function build(Billing $billing): OnlinePaymentRequest
    {
        $billing->load([
            'patient',
            'branch',
            'discount',
            'referral.doctor' => fn (Relation $query) => $query->withTrashed(),
            'items' => fn (Relation $query) => $query->orderBy('id'),
            'items.testItem' => fn (Relation $query) => $query->withTrashed(),
        ]);

        $patient = $billing->patient;
        $billedAt = $billing->billed_at->toImmutable();

        return new OnlinePaymentRequest(
            billingId: $billing->id,
            invoiceNo: $billing->invoice_no,
            billedAt: $billedAt,
            branchName: $billing->branch?->name,
            patient: new PaymentPatient(
                patientNo: $patient->patient_no,
                name: $patient->name,
                ageLabel: $patient->ageLabelOn($billedAt),
                gender: $patient->gender?->value,
                phone: $patient->phone,
            ),
            referredBy: $this->referredBy($billing),
            lines: $billing->items->map(fn (BillingItem $item): PaymentLine => new PaymentLine(
                code: $item->testItem->code,
                name: $item->testItem->name,
                departmentName: $item->testItem->department_name,
                rate: $item->rate,
                quantity: $item->quantity,
                amount: $item->amount,
                discountAmount: $item->discount_amount,
                netAmount: $item->net_amount,
            ))->values()->all(),
            subtotalAmount: $billing->subtotal_amount,
            discountAmount: $billing->discount_amount,
            discountLabel: $billing->discount?->name,
            roundingAmount: 0,
            totalAmount: $billing->amount,
            payableAmount: $billing->dueAmount(),
            discountPendingApproval: $billing->hasPendingDiscount(),
        );
    }

    /**
     * "Self" for a self referral, else the referring doctor's name.
     */
    private function referredBy(Billing $billing): ?string
    {
        $referral = $billing->referral;

        if ($referral === null) {
            return null;
        }

        return $referral->is_self_referral ? 'Self' : $referral->doctor?->name;
    }
}
