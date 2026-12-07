<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\TestItemData;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\TestItemAttributes;

/**
 * Adds a test item to the catalog (Diagnostic System > Configuration > Exams). An active item can be billed straight
 * away. The item's unique code is the guard against a double submit.
 */
final class CreateTestItem
{
    public function __construct(
        private readonly TestItemAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(TestItemData $data): TestItem
    {
        return DB::transaction(function () use ($data): TestItem {
            $item = new TestItem;
            $this->attributes->fill($item, $data);
            $item->save();

            $this->auditLogger->record(AuditAction::TestItemCreated, $item, newValues: $item->getAttributes());

            return $item->load(['department', 'container']);
        });
    }
}
