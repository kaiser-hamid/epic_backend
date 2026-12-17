<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CorporateCheckupGroupData;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Exceptions\CollectionItemsMismatch;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\CorporateCheckupGroupItem;
use Modules\Shared\Billing\Queries\ShowCorporateCheckupGroup;
use Modules\Shared\Billing\Services\CorporateCheckupGroupNames;
use Modules\Shared\Billing\Services\HealthPackageComposition;

/**
 * Edits a company's checkup exam group: name, items, price, delivery hours and status (a deactivated group can't be
 * billed, nor given to an employee). The same rules as a new one apply. Bills already issued keep what they were
 * billed with; the employees still to be billed get the group as it is now.
 */
final class UpdateCorporateCheckupGroup
{
    public function __construct(
        private readonly HealthPackageComposition $composition,
        private readonly CorporateCheckupGroupNames $names,
        private readonly AuditLogger $auditLogger,
        private readonly ShowCorporateCheckupGroup $showGroup,
    ) {}

    /**
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     */
    public function handle(User $actor, CorporateCheckupGroup $group, CorporateCheckupGroupData $data): CorporateCheckupGroup
    {
        $lines = $this->composition->lines($data->items);
        $this->composition->checkLines($lines, $data->isActive, $data->packagePrice, [
            'name' => $this->names->error($group->corporate, $group, $data->name),
        ]);

        try {
            DB::transaction(function () use ($actor, $group, $data, $lines): void {
                $group = CorporateCheckupGroup::query()->lockForUpdate()->findOrFail($group->id);
                $oldItems = $this->itemsOf($group);

                $group->fill([
                    'name' => trim($data->name),
                    'package_price' => $data->packagePrice,
                    'delivery_hours' => $data->deliveryHours,
                    'is_active' => $data->isActive,
                ]);
                $changes = array_keys($group->getDirty());
                $new = $group->only($changes);
                $original = array_intersect_key($group->getOriginal(), $new);

                $this->composition->saveItems($group, $lines);
                $newItems = $this->itemsOf($group);

                if ($changes === [] && $oldItems === $newItems) {
                    return;
                }

                $group->updated_by = $actor->id;
                $group->save();

                $itemsChanged = $oldItems !== $newItems;

                $this->auditLogger->record(
                    AuditAction::CorporateCheckupGroupUpdated,
                    $group,
                    [...$original, ...($itemsChanged ? ['items' => $oldItems] : [])],
                    [...$new, ...($itemsChanged ? ['items' => $newItems] : [])],
                );
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => CorporateCheckupGroupNames::TAKEN]);
        }

        return $this->showGroup->get($group);
    }

    /**
     * @return list<array{test_item_id: int, quantity: int}>
     */
    private function itemsOf(CorporateCheckupGroup $group): array
    {
        return $group->items()->get()
            ->map(fn (CorporateCheckupGroupItem $item): array => ['test_item_id' => $item->test_item_id, 'quantity' => $item->quantity])
            ->values()
            ->all();
    }
}
