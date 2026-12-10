<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\UrgentDeliveryItemData;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\ServiceChargesDepartmentMissing;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Checks an urgent delivery item form, then fills the item (new or existing) with it:
 *
 * - A new item goes under Service Charges (`Department::SERVICE_CHARGES`), which must be active.
 * - Its code is `DC` + its rate in taka, three digits (50 tk → `DC050`), and must be free. The rate therefore never
 *   changes: a new price is a new item (deactivate the old one).
 * - The maximum number of urgent lines, when set, is not below the minimum.
 * - It is never discounted.
 */
final class UrgentDeliveryItemAttributes
{
    public function __construct(private readonly ExamCode $examCode) {}

    /**
     * @throws ValidationException
     * @throws ServiceChargesDepartmentMissing
     */
    public function fill(TestItem $item, UrgentDeliveryItemData $data): void
    {
        $code = $item->exists ? $item->code : self::codeFor($data->rate);

        $errors = array_filter([
            'rate' => $this->rateError($item, $data, $code),
            'urgent_max_lines' => $data->urgentMaxLines !== null && $data->urgentMaxLines < $data->urgentMinLines
                ? 'The maximum cannot be less than the minimum.'
                : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if (! $item->exists) {
            $department = Department::query()
                ->where('code', Department::SERVICE_CHARGES)
                ->where('is_active', true)
                ->first() ?? throw new ServiceChargesDepartmentMissing;

            $item->fill([
                'code' => $code,
                'kind' => TestItemKind::UrgentDelivery,
                'department_id' => $department->id,
                'department_name' => $department->name,
                'rate' => $data->rate,
                'discount_group' => null,
                'discount_rate_bp' => 0,
                'discount_not_allowed' => true,
            ]);
        }

        $item->fill([
            'name' => $data->name,
            'urgent_min_lines' => $data->urgentMinLines,
            'urgent_max_lines' => $data->urgentMaxLines,
            'is_active' => $data->isActive,
        ]);
    }

    /**
     * `DC` + the rate in whole taka, at least three digits: 5000 paisa → `DC050`.
     */
    private static function codeFor(int $ratePaisa): string
    {
        return ExamCode::URGENT_DELIVERY_PREFIX.str_pad((string) intdiv($ratePaisa, 100), 3, '0', STR_PAD_LEFT);
    }

    private function rateError(TestItem $item, UrgentDeliveryItemData $data, string $code): ?string
    {
        if ($item->exists) {
            return $data->rate === $item->rate
                ? null
                : "The rate cannot change: it makes the code {$code}. Add a new item with the new rate and deactivate this one.";
        }

        return $this->examCode->isTaken($code)
            ? "{$code} is already taken by another item with this rate. Edit or reactivate that one instead."
            : null;
    }
}
