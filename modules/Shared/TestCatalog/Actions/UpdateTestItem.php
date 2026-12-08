<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\TestItemData;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\TestItemAttributes;

/**
 * Edits a test item, its status included: a deactivated item can no longer be billed. The code, kind and department
 * never change. Saved bills keep the rate, discount and delivery time they were billed with; their lines show the item's
 * current name.
 */
final class UpdateTestItem
{
    public function __construct(
        private readonly TestItemAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(TestItem $item, TestItemData $data): TestItem
    {
        return DB::transaction(function () use ($item, $data): TestItem {
            $this->attributes->fill($item, $data);
            $changes = $item->getDirty();

            if ($changes !== []) {
                $original = Arr::only($item->getOriginal(), array_keys($changes));
                $item->save();
                $this->auditLogger->record(AuditAction::TestItemUpdated, $item, $original, $item->only(array_keys($changes)));
            }

            return $item->load(['department', 'container']);
        });
    }
}
