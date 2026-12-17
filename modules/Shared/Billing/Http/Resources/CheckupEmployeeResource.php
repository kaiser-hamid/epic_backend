<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\CorporateEmployee;

/**
 * An employee as Corp. Pre-health Entry shows them: the employee (`CorporateEmployeeResource`) plus, once picked,
 * `address` (their company's, the patient's address on the bill) and `group` in full (its items and today's totals,
 * `CorporateCheckupGroupResource`).
 *
 * @mixin CorporateEmployee
 */
final class CheckupEmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $employee = CorporateEmployeeResource::make($this->resource)->toArray($request);

        if (! $this->relationLoaded('corporate')) {
            return $employee;
        }

        return [
            ...$employee,
            'corporate' => ['id' => $this->corporate->id, 'code' => $this->corporate->code, 'name' => $this->corporate->name],
            'address' => $this->corporate->address,
            'group' => CorporateCheckupGroupResource::make($this->group)->toArray($request),
        ];
    }
}
