<?php

namespace Modules\Shared\Support\Validation;

use Attribute;
use Spatie\LaravelData\Attributes\Validation\CustomValidationAttribute;
use Spatie\LaravelData\Support\Validation\ValidationPath;

/**
 * `#[MobileNumber]` on a Data property: validates it with `BangladeshiMobile`. A nullable property still accepts
 * null; an empty string is not a number.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class MobileNumber extends CustomValidationAttribute
{
    /**
     * @return array<object|string>
     */
    public function getRules(ValidationPath $path): array
    {
        return [new BangladeshiMobile];
    }
}
