<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\TestItemData;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\ExamCodesExhausted;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Checks a test item form against the catalog rules, then fills the item (new or existing) with it. Every broken
 * rule is reported at once, on its field:
 *
 * - `code` is generated on create (`ExamCode`) unless one of the department's free reserved codes is picked; like
 *   `kind` and the department, it never changes once created.
 * - A new item's department must be active. `department_name` is copied from it.
 * - Only exams have delivery hours, a gender and collection settings; only urgent delivery items have an urgent
 *   line range (the minimum required, the maximum not below it); only consumables have a role (required).
 * - An exam's container is an active consumable with the `container` role.
 * - Discount Not Allowed and an own discount of 0 % are one setting: either saves both, so ticking it zeroes any own
 *   discount sent with it.
 * - At most one active item holds each needle role (`needle`, `child_needle`); the database's partial unique index
 *   stays the lasting guard.
 */
final class TestItemAttributes
{
    public function __construct(private readonly ExamCode $examCode) {}

    /**
     * @throws ValidationException
     * @throws ExamCodesExhausted
     */
    public function fill(TestItem $item, TestItemData $data): void
    {
        $department = Department::query()->findOrFail($data->departmentId);

        $errors = [
            ...$this->identityErrors($item, $data, $department),
            ...$this->kindErrors($data),
            ...$this->containerErrors($data),
            ...$this->needleRoleErrors($item, $data),
        ];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $discountNotAllowed = $data->discountNotAllowed || $data->discountRateBp === 0;

        $item->fill([
            'code' => $this->code($item, $data, $department),
            'name' => $data->name,
            'short_name' => $data->shortName,
            'kind' => $data->kind,
            'department_id' => $department->id,
            'department_name' => $department->name,
            'discount_group' => $data->discountGroup,
            'rate' => $data->rate,
            'old_rate' => $data->oldRate,
            'discount_rate_bp' => $discountNotAllowed ? 0 : $data->discountRateBp,
            'discount_not_allowed' => $discountNotAllowed,
            'normal_delivery_hours' => $data->normalDeliveryHours,
            'urgent_delivery_hours' => $data->urgentDeliveryHours,
            'gender' => $data->gender,
            'urgent_min_lines' => $data->urgentMinLines,
            'urgent_max_lines' => $data->urgentMaxLines,
            'container_item_id' => $data->containerItemId,
            'collect_individually' => $data->collectIndividually,
            'needle' => $data->needle,
            'collection_count' => $data->collectionCount,
            'consumable_role' => $data->consumableRole,
            'is_active' => $data->isActive,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function identityErrors(TestItem $item, TestItemData $data, Department $department): array
    {
        if ($item->exists) {
            return array_filter([
                'code' => $data->code === $item->code ? null : 'The code cannot change.',
                'kind' => $data->kind === $item->kind ? null : 'The kind cannot change.',
                'department_id' => $data->departmentId === $item->department_id ? null : 'The department cannot change.',
            ]);
        }

        return array_filter([
            'department_id' => $department->is_active ? null : 'Pick an active department.',
            'code' => $data->code === null || $this->examCode->isFreeReservedCode($department, $data->code)
                ? null
                : 'Pick a free reserved code of this department.',
        ]);
    }

    /**
     * The saved code on edit; on create the picked reserved code, or the department's next generated one.
     *
     * @throws ExamCodesExhausted
     */
    private function code(TestItem $item, TestItemData $data, Department $department): string
    {
        if ($item->exists) {
            return $item->code;
        }

        return $data->code === null ? $this->examCode->next($department) : mb_strtoupper($data->code);
    }

    /**
     * @return array<string, string>
     */
    private function kindErrors(TestItemData $data): array
    {
        $errors = [];

        if (! $data->kind->isExam()) {
            $examOnly = [
                'normal_delivery_hours' => $data->normalDeliveryHours !== null,
                'urgent_delivery_hours' => $data->urgentDeliveryHours !== null,
                'gender' => $data->gender !== null,
                'container_item_id' => $data->containerItemId !== null,
                'collect_individually' => $data->collectIndividually,
                'needle' => $data->needle !== NeedleRequirement::None,
                'collection_count' => $data->collectionCount !== 1,
            ];

            foreach (array_keys(array_filter($examOnly)) as $field) {
                $errors[$field] = 'Only exams have this setting.';
            }
        }

        if ($data->kind === TestItemKind::UrgentDelivery) {
            if ($data->urgentMinLines === null) {
                $errors['urgent_min_lines'] = 'An urgent delivery item needs the minimum number of urgent lines it allows.';
            } elseif ($data->urgentMaxLines !== null && $data->urgentMaxLines < $data->urgentMinLines) {
                $errors['urgent_max_lines'] = 'The maximum cannot be less than the minimum.';
            }
        } else {
            foreach (['urgent_min_lines' => $data->urgentMinLines, 'urgent_max_lines' => $data->urgentMaxLines] as $field => $value) {
                if ($value !== null) {
                    $errors[$field] = 'Only urgent delivery items allow urgent lines.';
                }
            }
        }

        if ($data->kind === TestItemKind::Consumable && $data->consumableRole === null) {
            $errors['consumable_role'] = 'A consumable needs its role.';
        } elseif ($data->kind !== TestItemKind::Consumable && $data->consumableRole !== null) {
            $errors['consumable_role'] = 'Only consumables have a role.';
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    private function containerErrors(TestItemData $data): array
    {
        if ($data->containerItemId === null || ! $data->kind->isExam()) {
            return [];
        }

        $isContainer = TestItem::query()
            ->whereKey($data->containerItemId)
            ->where('kind', TestItemKind::Consumable)
            ->where('consumable_role', ConsumableRole::Container)
            ->where('is_active', true)
            ->exists();

        return $isContainer ? [] : ['container_item_id' => 'Pick an active container.'];
    }

    /**
     * @return array<string, string>
     */
    private function needleRoleErrors(TestItem $item, TestItemData $data): array
    {
        $role = $data->consumableRole;

        if ($data->kind !== TestItemKind::Consumable || ! $data->isActive
            || ! in_array($role, [ConsumableRole::Needle, ConsumableRole::ChildNeedle], true)) {
            return [];
        }

        $taken = TestItem::query()
            ->where('consumable_role', $role)
            ->where('is_active', true)
            ->when($item->exists, fn ($query) => $query->whereKeyNot($item->id))
            ->exists();

        return $taken ? ['consumable_role' => "Another active item is already the {$role->label()}. Deactivate it first."] : [];
    }
}
