<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\ApproveInvoiceDiscount;
use Modules\Shared\Billing\Actions\RejectInvoiceDiscount;
use Modules\Shared\Billing\Data\ApproveInvoiceDiscountData;
use Modules\Shared\Billing\Data\RejectInvoiceDiscountData;
use Modules\Shared\Billing\Http\Resources\DiscountApprovalResource;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ListDiscountApprovals;

/**
 * The cash in-charge's Discount approvals: the list (bill discounts and Exam Adds), and Approve / Reject on a bill's
 * own discount (an Exam Add's: `ItemAdditionApprovalController`).
 */
final class InvoiceDiscountController
{
    public function __construct(
        private readonly ListDiscountApprovals $listDiscountApprovals,
        private readonly ApproveInvoiceDiscount $approveInvoiceDiscount,
        private readonly RejectInvoiceDiscount $rejectInvoiceDiscount,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return DiscountApprovalResource::collection($this->listDiscountApprovals->get($request->user(), $request));
    }

    public function approve(Request $request, Billing $billing, ApproveInvoiceDiscountData $data): InvoiceResource
    {
        return InvoiceResource::make($this->approveInvoiceDiscount->handle($request->user(), $billing, $data));
    }

    public function reject(Request $request, Billing $billing, RejectInvoiceDiscountData $data): InvoiceResource
    {
        return InvoiceResource::make($this->rejectInvoiceDiscount->handle($request->user(), $billing, $data));
    }
}
