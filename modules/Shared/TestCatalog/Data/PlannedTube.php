<?php

namespace Modules\Shared\TestCatalog\Data;

/**
 * One tube a bill's exams are collected in, labelled with one LAB No: its container (null when the exam has none set
 * up, so nothing is billed for it), department, sample type and collection time (null = the first draw). `ownTube`
 * when it holds one exam that never shares (collected individually, or with no container set up).
 */
final readonly class PlannedTube
{
    /**
     * @param  list<PlannedCollection>  $collections  in bill order
     */
    public function __construct(
        public ?int $containerItemId,
        public int $departmentId,
        public ?int $sampleTypeId,
        public ?int $collectionTimeId,
        public bool $ownTube,
        public array $collections,
    ) {}
}
