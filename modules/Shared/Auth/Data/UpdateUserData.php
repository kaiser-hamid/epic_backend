<?php

namespace Modules\Shared\Auth\Data;

use Modules\Shared\Auth\Enums\Designation;
use Modules\Shared\Support\Validation\MobileNumber;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Optional;

/**
 * Profile fields only. The employee id and username never change; status, password, lock and permissions
 * each have their own action.
 */
#[MapName(SnakeCaseMapper::class)]
final class UpdateUserData extends Data
{
    public function __construct(
        #[Max(255)]
        public Optional|string $name,
        public Optional|Designation $designation,
        #[MobileNumber]
        public Optional|string|null $phone,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return AccountRules::messages();
    }
}
