<?php

namespace Modules\Shared\Doctor\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Doctor\Models\DoctorDepartment;

/**
 * @mixin DoctorDepartment
 */
final class DoctorDepartmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'numbering_code' => $this->numbering_code,
        ];
    }
}
