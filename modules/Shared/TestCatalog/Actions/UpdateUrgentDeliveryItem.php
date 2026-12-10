<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\UrgentDeliveryItemData;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\UrgentDeliveryItemAttributes;

/**
 * Edits an urgent delivery item's name, urgent line range and status (a deactivated one can no longer be billed).
 * Its code and rate never change. Saved bills keep the rate they were billed with.
 */
final class UpdateUrgentDeliveryItem
{
    public function __construct(
        private readonly UrgentDeliveryItemAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(TestItem $item, UrgentDeliveryItemData $data): TestItem
    {
        return DB::transaction(function () use ($item, $data): TestItem {
            $this->attributes->fill($item, $data);
            $changes = $item->getDirty();

            if ($changes !== []) {
                $original = Arr::only($item->getOriginal(), array_keys($changes));
                $item->save();
                $this->auditLogger->record(AuditAction::TestItemUpdated, $item, $original, $item->only(array_keys($changes)));
            }

            return $item;
        });
    }
}
