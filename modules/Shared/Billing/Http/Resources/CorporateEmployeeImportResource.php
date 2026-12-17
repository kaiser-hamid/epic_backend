<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An employee sheet imported: how many employees it added (`imported`).
 *
 * @property int $resource
 */
final class CorporateEmployeeImportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['imported' => $this->resource];
    }
}
