<?php

namespace Modules\Shared\Doctor\Services;

use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Doctor\Models\DoctorDepartment;
use Modules\Shared\Numbering\Contracts\NumberGenerator;

/**
 * Doctor codes, e.g. `DMD00001`: `D`, the department's two-letter numbering code, then that department's own
 * counter padded to five digits. A code already in use (imported doctors, counters cleared by `data:reset`) is
 * skipped, so a new doctor never takes an existing code.
 */
final class DoctorCode
{
    public const SEQUENCE = 'sh.doctor';

    public function __construct(private readonly NumberGenerator $numbers) {}

    public function next(DoctorDepartment $department): string
    {
        do {
            $value = $this->numbers->next(self::SEQUENCE, (string) $department->id);
            $code = 'D'.$department->numbering_code.str_pad((string) $value, 5, '0', STR_PAD_LEFT);
        } while (Doctor::withTrashed()->where('code', $code)->exists());

        return $code;
    }
}
