<?php

namespace Modules\Shared\TestCatalog\Data;

/**
 * One sample a bill's exams are collected in, labelled with one LAB No: its tube item (null when the patient brings
 * the sample, so nothing is billed for it), department, sample type and collection sequence (1 = the first draw).
 * `ownTube` when it holds one exam that never shares (collected individually, or brought by the patient).
 */
final readonly class PlannedTube
{
    /**
     * @param  list<PlannedCollection>  $collections  in bill order
     */
    public function __construct(
        public ?int $tubeItemId,
        public int $departmentId,
        public ?int $sampleTypeId,
        public int $sequence,
        public bool $ownTube,
        public array $collections,
    ) {}
}
