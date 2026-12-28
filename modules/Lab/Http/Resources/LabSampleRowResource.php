<?php

namespace Modules\Lab\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Lab\Data\LabSampleRow;

/**
 * A row of the Not Collected or Collected list.
 *
 * @property LabSampleRow $resource
 */
final class LabSampleRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            ...LabSampleResource::make($row->sample)->toArray($request),
            'invoice_no' => $row->invoice?->invoiceNo,
            'patient' => LabSampleCollectionResource::patient($row->patient),
            'is_urgent' => $row->isUrgent,
        ];
    }
}
