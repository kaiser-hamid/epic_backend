<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\CollectionTimeData;
use Modules\Shared\TestCatalog\Models\CollectionTime;

/**
 * Checks a collection time form, then fills the collection time (new or existing): the name is unique (case ignored).
 */
final class CollectionTimeAttributes
{
    /**
     * @throws ValidationException
     */
    public function fill(CollectionTime $collectionTime, CollectionTimeData $data): void
    {
        $nameTaken = CollectionTime::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($data->name)])
            ->when($collectionTime->exists, fn ($query) => $query->whereKeyNot($collectionTime->id))
            ->exists();

        if ($nameTaken) {
            throw ValidationException::withMessages(['name' => 'This name is already taken.']);
        }

        $collectionTime->fill([
            'name' => $data->name,
            'minutes_after' => $data->minutesAfter,
            'sort_order' => $data->sortOrder,
            'is_active' => $data->isActive,
        ]);
    }
}
