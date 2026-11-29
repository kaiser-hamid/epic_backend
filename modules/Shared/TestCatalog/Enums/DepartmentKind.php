<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * Whether a department's items are work for the module that owns its test type, or charges only.
 *
 * A bill with at least one `process` line of a test type opens that module's record (a Blood Component or Blood
 * Bank Service item opens a Blood Bank case), and the test type's `charge` lines on the same bill go with it. A bill
 * with only `charge` lines (bed charges, the additional donor charge) opens nothing.
 */
enum DepartmentKind: string
{
    case Process = 'process';
    case Charge = 'charge';

    public function label(): string
    {
        return match ($this) {
            self::Process => 'Process',
            self::Charge => 'Charge',
        };
    }
}
