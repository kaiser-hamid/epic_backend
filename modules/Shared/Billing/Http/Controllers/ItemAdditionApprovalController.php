<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\ApproveItemAddition;
use Modules\Shared\Billing\Actions\RejectItemAddition;
use Modules\Shared\Billing\Data\ApproveInvoiceDiscountData;
use Modules\Shared\Billing\Data\RejectInvoiceDiscountData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;

/**
 * The cash in-charge's decision on one Exam Add's discount (answering with the bill); listed on Discount approvals.
 */
final class ItemAdditionApprovalController
{
    public function __construct(
        private readonly ApproveItemAddition $approveItemAddition,
        private readonly RejectItemAddition $rejectItemAddition,
    ) {}

    public function approve(Request $request, Billing $billing, BillingChange $change, ApproveInvoiceDiscountData $data): InvoiceResource
    {
        return InvoiceResource::make($this->approveItemAddition->handle($request->user(), $billing, $change, $data));
    }

    public function reject(Request $request, Billing $billing, BillingChange $change, RejectInvoiceDiscountData $data): InvoiceResource
    {
        return InvoiceResource::make($this->rejectItemAddition->handle($request->user(), $billing, $change, $data));
    }
}
