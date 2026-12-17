<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\Corporate;

/**
 * A company Corp. Pre-health Entry offers: `id`, `code`, `name` and `address` (the patient's address on its bills).
 *
 * @mixin Corporate
 */
final class CheckupCompanyOptionResource extends JsonResource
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
        ];
    }
}
