<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\SampleType;

/**
 * The dropdown options of an exam's Additional Settings: active sample types (by name), collection times and report
 * groups (by sort order, then name).
 */
final class ListExamSettingOptions
{
    /**
     * @return Collection<int, SampleType>
     */
    public function sampleTypes(): Collection
    {
        return SampleType::query()->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, CollectionTime>
     */
    public function collectionTimes(): Collection
    {
        return CollectionTime::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, ReportGroup>
     */
    public function reportGroups(): Collection
    {
        return ReportGroup::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }
}
