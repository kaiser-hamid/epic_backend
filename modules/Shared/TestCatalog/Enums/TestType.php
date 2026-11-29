<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * The top of the catalog: Test Type › Department › Test Item. An item's test type is its department's.
 *
 * It decides which bill copy the item prints on (every Lab and Outsourcing item on the one Lab Copy, where the
 * sample is collected; each other department on its own Non-Lab Copy), and which module, if any, opens its own
 * record from the bill (a Blood Bank process item opens a Blood Bank case).
 */
enum TestType: string
{
    case Lab = 'lab';
    case Imaging = 'imaging';
    case BloodBank = 'blood_bank';
    case Dental = 'dental';
    case Outsourcing = 'outsourcing';

    public function label(): string
    {
        return match ($this) {
            self::Lab => 'Lab (Pathology)',
            self::Imaging => 'Non-Lab (Imaging)',
            self::BloodBank => 'Blood Bank',
            self::Dental => 'Dental',
            self::Outsourcing => 'Outsourcing',
        };
    }

    public function printsOnLabCopy(): bool
    {
        return match ($this) {
            self::Lab, self::Outsourcing => true,
            self::Imaging, self::BloodBank, self::Dental => false,
        };
    }
}
