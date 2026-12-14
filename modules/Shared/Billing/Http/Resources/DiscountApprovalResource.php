<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\DiscountApprovalEntry;
use Modules\Shared\Billing\Enums\DiscountApprovalType;

/**
 * One row of the Discount approvals list: `key` (unique across both kinds), `type` and `type_label`, and the record
 * to decide: `invoice` (the bill, as `InvoiceResource`) for a bill discount, or `exam_add` (as
 * `ItemAdditionApprovalResource`) for an Exam Add; the other is null.
 *
 * @property DiscountApprovalEntry $resource
 */
final class DiscountApprovalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $entry = $this->resource;

        return [
            'key' => $entry->key(),
            'type' => $entry->type->value,
            'type_label' => $entry->type->label(),
            'invoice' => $entry->type === DiscountApprovalType::InvoiceDiscount ? InvoiceResource::make($entry->billing) : null,
            'exam_add' => $entry->type === DiscountApprovalType::ExamAdd ? ItemAdditionApprovalResource::make($entry->change) : null,
        ];
    }
}
