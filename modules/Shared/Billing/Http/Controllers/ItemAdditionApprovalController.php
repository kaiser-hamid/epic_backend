<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\ApproveItemAddition;
use Modules\Shared\Billing\Actions\RejectItemAddition;
use Modules\Shared\Billing\Data\ApproveInvoiceDiscountData;
use Modules\Shared\Billing\Data\RejectInvoiceDiscountData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Http\Resources\ItemAdditionApprovalResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Queries\ListItemAdditionApprovals;

/**
 * Exam Add approvals: the list, and the cash in-charge's decision on one add's discount (answering with the bill).
 */
final class ItemAdditionApprovalController
{
    public function __construct(
        private readonly ListItemAdditionApprovals $listItemAdditionApprovals,
        private readonly ApproveItemAddition $approveItemAddition,
        private readonly RejectItemAddition $rejectItemAddition,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ItemAdditionApprovalResource::collection($this->listItemAdditionApprovals->get($request));
    }

    public function approve(Request $request, Billing $billing, BillingChange $change, ApproveInvoiceDiscountData $data): InvoiceResource
    {
        return InvoiceResource::make($this->approveItemAddition->handle($request->user(), $billing, $change, $data));
    }

    public function reject(Request $request, Billing $billing, BillingChange $change, RejectInvoiceDiscountData $data): InvoiceResource
    {
        return InvoiceResource::make($this->rejectItemAddition->handle($request->user(), $billing, $change, $data));
    }
}
