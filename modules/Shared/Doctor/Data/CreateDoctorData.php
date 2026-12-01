<?php

namespace Modules\Shared\Doctor\Data;

use Illuminate\Validation\Rule;
use Modules\Shared\Support\Validation\MobileNumber;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * A referring doctor with the minimum details. The code is generated from the department.
 */
#[MapName(SnakeCaseMapper::class)]
final class CreateDoctorData extends Data
{
    public function __construct(
        public int $departmentId,
        #[Max(255)]
        public string $name,
        #[Max(255)]
        public string $degree,
        #[Max(255)]
        public ?string $address = null,
        #[MobileNumber]
        public ?string $phone = null,
    ) {}

    /**
     * Only an active department can take new doctors.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return [
            'department_id' => [
                'required',
                'integer',
                Rule::exists('sh_doctor_departments', 'id')->where('is_active', true)->withoutTrashed(),
            ],
        ];
    }
}
