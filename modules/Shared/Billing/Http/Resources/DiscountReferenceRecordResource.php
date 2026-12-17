<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;

/**
 * An entry of a Config > Marketing list. `kind` is `{value, label}` on the lists with kinds and null on the others;
 * `scope` (`{value, label}`, what a corporate is engaged for) on the corporates list only;
 * `is_used` says whether a bill names it (it can then only be deactivated, not deleted).
 *
 * @property Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard $resource
 */
final class DiscountReferenceRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $record = $this->resource;
        $kind = $record instanceof DirectorShareholder || $record instanceof SpecialDoctorWard ? $record->kind : null;

        return [
            'id' => $record->id,
            'code' => $record->code,
            'name' => $record->name,
            'kind' => $kind === null ? null : ['value' => $kind->value, 'label' => $kind->label()],
            'scope' => $record instanceof Corporate ? ['value' => $record->scope->value, 'label' => $record->scope->label()] : null,
            'address' => $record->address,
            'phone' => $record->phone,
            'is_active' => $record->is_active,
            'is_used' => (bool) $record->getAttribute('discounted_bills_exists'),
            'created_at' => $record->created_at?->toIso8601String(),
            'updated_at' => $record->updated_at?->toIso8601String(),
        ];
    }
}
