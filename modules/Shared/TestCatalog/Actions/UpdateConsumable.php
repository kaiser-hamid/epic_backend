<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\ConsumableData;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\ConsumableAttributes;

/**
 * Edits a consumable's name, child flag (needles), rate and status (a deactivated one is no longer added to bills, or
 * offered as an exam's tube). Its code and type never change. Saved bills keep the rate they were billed with.
 */
final class UpdateConsumable
{
    public function __construct(
        private readonly ConsumableAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(TestItem $item, ConsumableData $data): TestItem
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
