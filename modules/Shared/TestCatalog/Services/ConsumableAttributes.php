<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\ConsumableData;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\ExamCodesExhausted;
use Modules\Shared\TestCatalog\Exceptions\MasterCodesExhausted;
use Modules\Shared\TestCatalog\Exceptions\ServiceChargesDepartmentMissing;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Checks a consumable form, then fills the item (new or existing) with it. Every broken rule is reported at once:
 *
 * - A new consumable goes under Service Charges (`Department::SERVICE_CHARGES`), which must be active.
 * - A needle's code is the role's prefix + three digits, like an exam code (`ExamCode`): generated (`NDL011`) unless
 *   one of the role's free reserved codes is picked (`NDL100`). A container's is `C` + four digits (`C0001`,
 *   `MasterCode`), generated only. The code and role never change.
 * - At most one active item holds each needle role (`needle`, `child_needle`); the database's partial unique index
 *   stays the lasting guard.
 * - It is never discounted.
 */
final class ConsumableAttributes
{
    public function __construct(
        private readonly ExamCode $examCode,
        private readonly MasterCode $masterCode,
    ) {}

    /**
     * @throws ValidationException
     * @throws ExamCodesExhausted
     * @throws MasterCodesExhausted
     * @throws ServiceChargesDepartmentMissing
     */
    public function fill(TestItem $item, ConsumableData $data): void
    {
        $errors = $this->identityErrors($item, $data);
        $errors['consumable_role'] ??= $this->needleRoleError($item, $data);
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
                'consumable_role' => $data->consumableRole,
                'department_id' => $department->id,
                'department_name' => $department->name,
                'discount_group' => null,
                'discount_rate_bp' => 0,
                'discount_not_allowed' => true,
            ]);
        }

        $item->fill([
            'name' => $data->name,
            'rate' => $data->rate,
            'is_active' => $data->isActive,
        ]);
    }

    /**
     * @throws ExamCodesExhausted
     * @throws MasterCodesExhausted
     */
    private function code(ConsumableData $data): string
    {
        return match (true) {
            $data->consumableRole->hasMasterCode() => $this->masterCode->nextContainer(),
            $data->code === null => $this->examCode->nextConsumable($data->consumableRole),
            default => mb_strtoupper($data->code),
        };
    }

    /**
     * @return array<string, string|null>
     */
    private function identityErrors(TestItem $item, ConsumableData $data): array
    {
        if ($item->exists) {
            return [
                'consumable_role' => $data->consumableRole === $item->consumable_role ? null : 'The type cannot change.',
            ];
        }

        $prefix = $data->consumableRole->codePrefix();

        return [
            'code' => match (true) {
                $data->code === null => null,
                $data->consumableRole->hasMasterCode() => 'A container code is generated; leave it empty.',
                $this->examCode->isFreeReservedCode($prefix, $data->code) => null,
                default => "Pick a free reserved code starting with {$prefix}.",
            },
        ];
    }

    private function needleRoleError(TestItem $item, ConsumableData $data): ?string
    {
        $role = $data->consumableRole;

        if (! $data->isActive || ! in_array($role, [ConsumableRole::Needle, ConsumableRole::ChildNeedle], true)) {
            return null;
        }

        $taken = TestItem::query()
            ->where('kind', TestItemKind::Consumable)
            ->where('consumable_role', $role)
            ->where('is_active', true)
            ->when($item->exists, fn ($query) => $query->whereKeyNot($item->id))
            ->exists();

        return $taken ? "Another active item is already the {$role->label()}. Deactivate it first." : null;
    }
}
