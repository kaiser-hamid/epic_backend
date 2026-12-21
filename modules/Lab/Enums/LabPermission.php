<?php

namespace Modules\Lab\Enums;

use Modules\Shared\Rbac\Contracts\PermissionDefinition;

/**
 * Lab (Pathology) permissions, granted per user per branch.
 */
enum LabPermission: string implements PermissionDefinition
{
    /** Module key; also the key a branch lists in `sh_branch_modules` when its lab runs on this system. */
    public const string MODULE = 'lab';

    case SampleView = 'lab.sample.view';
    case SampleCollect = 'lab.sample.collect';
    case SampleSplit = 'lab.sample.split';
    case SampleLabelPrint = 'lab.sample.print_label';

    public function module(): string
    {
        return self::MODULE;
    }

    public function moduleLabel(): string
    {
        return 'Pathology';
    }

    public function moduleOrder(): int
    {
        return 20;
    }

    /**
     * Branches move their lab off the vendor system one at a time.
     */
    public function isOptionalModule(): bool
    {
        return true;
    }

    public function group(): string
    {
        return 'Sample Collection';
    }

    public function description(): string
    {
        return match ($this) {
            self::SampleView => 'Open the sample collection screen and the pending and collected tube lists',
            self::SampleCollect => 'Collect a bill\'s pending tubes (all or some of them) and print their labels',
            self::SampleSplit => 'Move some exams of a pending tube onto a new LAB No (the bill does not change)',
            self::SampleLabelPrint => 'Print and reprint tube labels (a reprint needs a reason)',
        };
    }
}
