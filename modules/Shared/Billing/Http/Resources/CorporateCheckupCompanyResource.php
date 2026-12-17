<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\Corporate;

/**
 * A corporate on Marketing > Corporate Checkups: its code, name, address (the checkup patients' address), phone,
 * `scope` (`{value, label}`), status, and how many exam groups and employees it has and how many employees had their
 * checkup (`checked_up_count`); the counts are left out of a save's answer.
 *
 * @mixin Corporate
 */
final class CorporateCheckupCompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'scope' => ['value' => $this->scope->value, 'label' => $this->scope->label()],
            'is_active' => $this->is_active,
            'groups_count' => $this->whenCounted('groups'),
            'employees_count' => $this->whenCounted('employees'),
            'checked_up_count' => $this->whenHas('checked_up_count'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
