<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Config\Repository;
use Modules\Shared\Doctor\Models\Doctor;

/**
 * The doctor the Health Package Entry form fills in as the referral (`billing.health_package.default_doctor_code`),
 * or null when none is configured or it names no active doctor. The cashier may change it.
 */
final class DefaultHealthPackageDoctor
{
    public function __construct(private readonly Repository $config) {}

    public function get(): ?Doctor
    {
        $code = $this->config->get('billing.health_package.default_doctor_code');

        if (! is_string($code) || trim($code) === '') {
            return null;
        }

        return Doctor::query()->where('code', trim($code))->where('is_active', true)->first();
    }
}
