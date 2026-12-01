<?php

namespace Modules\Shared\Support\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A Bangladeshi mobile number: 11 digits, `01` then an operator digit 3–9 (`01712345678`). No spaces, dashes or
 * `+880`. Every phone number the ERP stores or searches by uses it (patients, donors, doctors, staff, branches).
 */
final class BangladeshiMobile implements ValidationRule
{
    public const PATTERN = '/^01[3-9]\d{8}$/';

    public const MESSAGE = 'Enter an 11-digit mobile number starting with 013 to 019.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1) {
            $fail(self::MESSAGE);
        }
    }
}
