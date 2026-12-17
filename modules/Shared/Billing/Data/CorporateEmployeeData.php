<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Modules\Shared\Patient\Enums\BloodGroup;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Support\Validation\MobileNumber;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\BeforeOrEqual;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\RequiredWithout;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * An employee on a corporate's checkup list (`POST` / `PUT billing/corporate-checkups/{company}/employees[/{id}]`, and
 * each row of an imported sheet), all fields every time. Cross-record rules (the group being the company's, the
 * employee ID free within the company) are checked by `CorporateEmployeeAttributes`.
 *
 * - `employee_code`: the company's own employee ID.
 * - `age_years` or `date_of_birth`: one is required; a given date of birth wins.
 * - `corporate_checkup_group_id`: the exam group they get, one of the company's.
 * - `idempotency_key` (create only, required there): one UUID per Add form.
 *
 * Conditionally required properties have no default value: laravel-data skips every rule of a defaulted
 * property that is missing from the payload.
 */
#[MapName(SnakeCaseMapper::class)]
final class CorporateEmployeeData extends Data
{
    public function __construct(
        #[Max(50)]
        public string $employeeCode,
        #[Max(255)]
        public string $name,
        #[MobileNumber]
        public string $phone,
        public Gender $gender,
        #[RequiredWithout('date_of_birth'), Between(0, 150)]
        public ?int $ageYears,
        #[Max(150)]
        public string $designation,
        public int $corporateCheckupGroupId,
        public bool $isActive = true,
        #[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d'), BeforeOrEqual('today')]
        public ?CarbonImmutable $dateOfBirth = null,
        public ?BloodGroup $bloodGroup = null,
        #[Max(30)]
        public ?string $nationalId = null,
        #[Uuid]
        public ?string $idempotencyKey = null,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'employee_code' => ['regex:/\S/'],
            'name' => ['regex:/\S/'],
            'designation' => ['regex:/\S/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'employee_code' => 'employee ID',
            'age_years' => 'age',
            'corporate_checkup_group_id' => 'exam group',
            'national_id' => 'NID',
        ];
    }
}
