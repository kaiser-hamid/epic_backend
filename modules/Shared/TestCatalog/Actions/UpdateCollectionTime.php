<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\CollectionTimeData;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Services\CollectionTimeAttributes;

/**
 * Edits a collection time, its status included. A deactivated collection time can no longer be picked (exams already set keep it).
 */
final class UpdateCollectionTime
{
    public function __construct(
        private readonly CollectionTimeAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(CollectionTime $collectionTime, CollectionTimeData $data): CollectionTime
    {
        return DB::transaction(function () use ($collectionTime, $data): CollectionTime {
            $this->attributes->fill($collectionTime, $data);
            $changes = $collectionTime->getDirty();

            if ($changes !== []) {
                $original = Arr::only($collectionTime->getOriginal(), array_keys($changes));
                $collectionTime->save();
                $this->auditLogger->record(AuditAction::CollectionTimeUpdated, $collectionTime, $original, $collectionTime->only(array_keys($changes)));
            }

            return $collectionTime;
        });
    }
}
