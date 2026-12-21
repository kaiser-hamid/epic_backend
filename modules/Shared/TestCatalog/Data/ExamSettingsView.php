<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * An exam's Additional Settings, with what they give one order of it: its needles and containers (`preview*`) and its
 * counts (legacy No of Sample Collection, No of Label, Number of Collection Time).
 */
final readonly class ExamSettingsView
{
    /**
     * @param  list<array{item: TestItem, quantity: int}>  $previewContainers
     */
    public function __construct(
        public TestItem $exam,
        public int $sampleCollectionCount,
        public int $labelCount,
        public int $collectionTimeCount,
        public int $previewNeedles,
        public array $previewContainers,
    ) {}
}
