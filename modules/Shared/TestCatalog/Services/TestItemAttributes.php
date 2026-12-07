<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\TestItemData;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Checks a test item form against the catalog rules, then fills the item (new or existing) with it. Every broken
 * rule is reported at once, on its field:
 *
 * - `code` is unique (deleted items included, case ignored) and, like `kind`, never changes once created.
 * - A new or changed department must be active. `department_name` is copied from it.
 * - Only exams have delivery hours, a gender and collection settings; only urgent delivery items have an urgent
 *   line range (the minimum required, the maximum not below it); only consumables have a role (required).
 * - An exam's container is an active consumable with the `container` role.
 * - At most one active item holds each needle role (`needle`, `child_needle`); the database's partial unique index
 *   stays the lasting guard.
 */
final class TestItemAttributes
{
    /**
     * @throws ValidationException
     */
    public function fill(TestItem $item, TestItemData $data): void
    {
        $errors = [
            ...$this->identityErrors($item, $data),
            ...$this->departmentErrors($item, $data),
            ...$this->kindErrors($data),
            ...$this->containerErrors($data),
            ...$this->needleRoleErrors($item, $data),
        ];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $item->fill([
            'code' => $data->code,
            'name' => $data->name,
            'short_name' => $data->shortName,
            'kind' => $data->kind,
            'department_id' => $data->departmentId,
            'department_name' => Department::query()->whereKey($data->departmentId)->value('name'),
            'discount_group' => $data->discountGroup,
            'rate' => $data->rate,
            'old_rate' => $data->oldRate,
            'vat_rate_bp' => $data->vatRateBp,
            'discount_rate_bp' => $data->discountRateBp,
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
    private function identityErrors(TestItem $item, TestItemData $data): array
    {
        if ($item->exists) {
            return array_filter([
                'code' => $data->code === $item->code ? null : 'The code cannot change.',
                'kind' => $data->kind === $item->kind ? null : 'The kind cannot change.',
            ]);
        }

        $taken = TestItem::withTrashed()->whereRaw('upper(code) = ?', [mb_strtoupper($data->code)])->exists();

        return $taken ? ['code' => 'This code is already taken.'] : [];
    }

    /**
     * @return array<string, string>
     */
    private function departmentErrors(TestItem $item, TestItemData $data): array
    {
        if ($item->exists && $item->department_id === $data->departmentId) {
            return [];
        }

        $active = Department::query()->whereKey($data->departmentId)->where('is_active', true)->exists();

        return $active ? [] : ['department_id' => 'Pick an active department.'];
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
