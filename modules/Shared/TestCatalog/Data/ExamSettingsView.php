<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * An exam's Additional Settings, with what they give one order of it: its counts (legacy No of Sample Collection and
 * No of Label: one per LAB No; collection times: the sequences it is drawn at) and the needles (for an adult) and
 * tubes it adds by itself (`preview*`).
 */
final readonly class ExamSettingsView
{
    /**
     * @param  list<array{item: TestItem, quantity: int}>  $previewNeedles
     * @param  list<array{item: TestItem, quantity: int}>  $previewTubes
     */
    public function __construct(
        public TestItem $exam,
        public int $sampleCollectionCount,
        public int $labelCount,
        public int $collectionTimeCount,
        public array $previewNeedles,
        public array $previewTubes,
    ) {}
}
