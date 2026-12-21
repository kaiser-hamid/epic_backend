<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\SampleTypeData;
use Modules\Shared\TestCatalog\Exceptions\MasterCodesExhausted;
use Modules\Shared\TestCatalog\Models\SampleType;

/**
 * Checks a sample type form, then fills the sample type (new or existing): the name is unique (case ignored); a new
 * one gets the next `S` code (`MasterCode`), which never changes.
 */
final class SampleTypeAttributes
{
    public function __construct(private readonly MasterCode $masterCode) {}

    /**
     * @throws ValidationException
     * @throws MasterCodesExhausted
     */
    public function fill(SampleType $sampleType, SampleTypeData $data): void
    {
        $nameTaken = SampleType::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($data->name)])
            ->when($sampleType->exists, fn ($query) => $query->whereKeyNot($sampleType->id))
            ->exists();

        if ($nameTaken) {
            throw ValidationException::withMessages(['name' => 'This name is already taken.']);
        }

        if (! $sampleType->exists) {
            $sampleType->code = $this->masterCode->nextSampleType();
        }

        $sampleType->fill(['name' => $data->name, 'is_active' => $data->isActive]);
    }
}
