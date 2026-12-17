<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\CorporateEmployee;

/**
 * An employee on a company's checkup list: their details, exam group (`{id, name, is_active}`) and `checkup`, their
 * live checkup bill (`{billing_id, invoice_no, billed_at}`) or null. `is_locked`: that bill keeps them from being
 * deleted until it is cancelled (they can still be edited).
 *
 * @mixin CorporateEmployee
 */
final class CorporateEmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $bill = $this->checkupBill;

        return [
            'id' => $this->id,
            'corporate_id' => $this->corporate_id,
            'employee_code' => $this->employee_code,
            'name' => $this->name,
            'phone' => $this->phone,
            'gender' => $this->gender->value,
            'age_years' => $this->age_years,
            'date_of_birth' => $this->date_of_birth->toDateString(),
            'age_label' => $this->ageLabel(),
            'designation' => $this->designation,
            'blood_group' => $this->blood_group?->value,
            'national_id' => $this->national_id,
            'is_active' => $this->is_active,
            'group' => [
                'id' => $this->group->id,
                'name' => $this->group->name,
                'is_active' => $this->group->is_active && ! $this->group->trashed(),
            ],
            'checkup' => $bill === null ? null : [
                'billing_id' => $bill->id,
                'invoice_no' => $bill->invoice_no,
                'billed_at' => $bill->billed_at->toIso8601String(),
            ],
            'is_locked' => $bill !== null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
