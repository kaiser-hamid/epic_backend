<?php

namespace Modules\Shared\Auth\Data;

/**
 * Validation shared by the account forms: every password (new user, admin reset, own change) is letters
 * and/or digits only, no special characters. Phone numbers use the shared `MobileNumber` rule.
 */
final class AccountRules
{
    public const PASSWORD_PATTERN = '/^[A-Za-z0-9]+$/';

    public const PASSWORD_MIN = 6;

    public const PASSWORD_MAX = 64;

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'password.regex' => 'Use letters and numbers only, without special characters.',
            'designation.required' => 'Select a designation.',
        ];
    }
}
