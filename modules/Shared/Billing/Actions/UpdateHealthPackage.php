<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\HealthPackageData;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Exceptions\CollectionItemsMismatch;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\Billing\Models\HealthPackageItem;
use Modules\Shared\Billing\Queries\ShowHealthPackage;
use Modules\Shared\Billing\Services\HealthPackageComposition;

/**
 * Edits a health package: name, items, price, delivery hours and status (a deactivated one is no longer offered on
 * a bill). The same rules as a new one apply (`HealthPackageComposition`). Bills already issued keep what they were
 * billed with.
 */
final class UpdateHealthPackage
{
    public function __construct(
        private readonly HealthPackageComposition $composition,
        private readonly AuditLogger $auditLogger,
        private readonly ShowHealthPackage $showHealthPackage,
    ) {}

    /**
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     */
    public function handle(User $actor, HealthPackage $package, HealthPackageData $data): HealthPackage
    {
        $lines = $this->composition->check($package, $data);

        try {
            DB::transaction(function () use ($actor, $package, $data, $lines): void {
                $package = HealthPackage::query()->lockForUpdate()->findOrFail($package->id);
                $oldItems = $this->itemsOf($package);

                $package->fill([
                    'name' => trim($data->name),
                    'gender' => $data->gender,
                    'package_price' => $data->packagePrice,
                    'delivery_hours' => $data->deliveryHours,
                    'is_active' => $data->isActive,
                ]);
                $changes = array_keys($package->getDirty());
                $new = $package->only($changes);
                $original = array_intersect_key($package->getOriginal(), $new);

                $this->composition->saveItems($package, $lines);
                $newItems = $this->itemsOf($package);

                if ($changes === [] && $oldItems === $newItems) {
                    return;
                }

                $package->updated_by = $actor->id;
                $package->save();

                $itemsChanged = $oldItems !== $newItems;

                $this->auditLogger->record(
                    AuditAction::HealthPackageUpdated,
                    $package,
                    [...$original, ...($itemsChanged ? ['items' => $oldItems] : [])],
                    [...$new, ...($itemsChanged ? ['items' => $newItems] : [])],
                );
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Another package already has this name.']);
        }

        return $this->showHealthPackage->get($package);
    }

    /**
     * @return list<array{test_item_id: int, quantity: int}>
     */
    private function itemsOf(HealthPackage $package): array
    {
        return $package->items()->get()
            ->map(fn (HealthPackageItem $item): array => ['test_item_id' => $item->test_item_id, 'quantity' => $item->quantity])
            ->values()
            ->all();
    }
}
