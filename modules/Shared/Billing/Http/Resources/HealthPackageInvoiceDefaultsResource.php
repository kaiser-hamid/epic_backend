<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Doctor\Http\Resources\DoctorResource;
use Modules\Shared\Doctor\Models\Doctor;

/**
 * What the Health Package Entry form starts with: `doctor`, the default referral doctor (`DoctorResource`), or null
 * when none is configured.
 *
 * @property-read Doctor|null $resource
 */
final class HealthPackageInvoiceDefaultsResource extends JsonResource
{
    public function __construct(?Doctor $doctor)
    {
        parent::__construct($doctor);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'doctor' => $this->resource === null ? null : DoctorResource::make($this->resource),
        ];
    }
}
