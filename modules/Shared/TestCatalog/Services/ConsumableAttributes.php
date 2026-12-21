<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\ConsumableData;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\ExamCodesExhausted;
use Modules\Shared\TestCatalog\Exceptions\ServiceChargesDepartmentMissing;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Checks a consumable form, then fills the item (new or existing) with it. Every broken rule is reported at once:
 *
 * - A new consumable goes under Service Charges (`Department::SERVICE_CHARGES`), which must be active.
 * - Its code is the type's prefix + three digits, like an exam code (`ExamCode`): generated (`CNT003`, `NDL011`)
 *   unless one of the type's free reserved codes is picked (`NDL100`). The code and type never change.
 * - Only a needle can be the child (butterfly) needle. Any number of needles may be active: each exam lists the ones
 *   it is drawn with (Vacuette & Needle).
 * - It is never discounted.
 */
final class ConsumableAttributes
{
    public function __construct(
        private readonly ExamCode $examCode,
    ) {}

    /**
     * @throws ValidationException
     * @throws ExamCodesExhausted
     * @throws ServiceChargesDepartmentMissing
     */
    public function fill(TestItem $item, ConsumableData $data): void
    {
        $errors = $this->identityErrors($item, $data);
        $errors['is_child'] ??= $this->childError($data);
        $errors = array_filter($errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if (! $item->exists) {
            $department = Department::query()
                ->where('code', Department::SERVICE_CHARGES)
                ->where('is_active', true)
                ->first() ?? throw new ServiceChargesDepartmentMissing;

            $item->fill([
                'code' => $this->code($data),
                'kind' => TestItemKind::Consumable,
                'consumable_type' => $data->consumableType,
                'department_id' => $department->id,
                'department_name' => $department->name,
                'discount_group' => null,
                'discount_rate_bp' => 0,
                'discount_not_allowed' => true,
            ]);
        }

        $item->fill([
            'name' => $data->name,
            'is_child' => $data->isChild,
            'rate' => $data->rate,
            'is_active' => $data->isActive,
        ]);
    }

    /**
     * @throws ExamCodesExhausted
     */
    private function code(ConsumableData $data): string
    {
        return $data->code === null ? $this->examCode->nextConsumable($data->consumableType) : mb_strtoupper($data->code);
    }

    /**
     * @return array<string, string|null>
     */
    private function identityErrors(TestItem $item, ConsumableData $data): array
    {
        if ($item->exists) {
            return [
                'consumable_type' => $data->consumableType === $item->consumable_type ? null : 'The type cannot change.',
            ];
        }

        $prefix = $data->consumableType->codePrefix();

        return [
            'code' => match (true) {
                $data->code === null => null,
                $this->examCode->isFreeReservedCode($prefix, $data->code) => null,
                default => "Pick a free reserved code starting with {$prefix}.",
            },
        ];
    }

    private function childError(ConsumableData $data): ?string
    {
        return $data->isChild && $data->consumableType !== ConsumableType::Needle ? 'Only a needle can be the child needle.' : null;
    }
}
