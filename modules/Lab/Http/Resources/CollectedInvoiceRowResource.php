<?php

namespace Modules\Lab\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Lab\Data\CollectedInvoiceRow;

/**
 * A row of the Collected list.
 *
 * @property CollectedInvoiceRow $resource
 */
final class CollectedInvoiceRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            'order_id' => $row->orderId,
            'invoice_no' => $row->invoice?->invoiceNo,
            'patient' => LabSampleCollectionResource::patient($row->patient),
            'collected_at' => $row->collectedAt->toIso8601String(),
        ];
    }
}
