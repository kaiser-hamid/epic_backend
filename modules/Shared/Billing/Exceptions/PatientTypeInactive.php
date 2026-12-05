<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The patient type is disabled (`sh_patient_types.is_active`): it is listed greyed out and no bill may use it.
 */
final class PatientTypeInactive extends DomainException
{
    public function __construct()
    {
        parent::__construct('This patient type is not offered at the moment.');
    }

    public function errorCode(): string
    {
        return 'PATIENT_TYPE_INACTIVE';
    }
}
