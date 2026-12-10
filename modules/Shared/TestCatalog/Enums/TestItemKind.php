<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * What a catalog item is on a bill.
 *
 * - `exam`: a test. It has a delivery time and a delivery status (normal or urgent), and takes the bill's rounding.
 * - `consumable`: a needle, tube or container (`ConsumableRole`). The form puts it on a bill with Add Vacuette, from
 *   the exams' collection settings (`CollectionItemsResolver`); it is never picked from the lookup.
 * - `urgent_delivery`: an urgent delivery charge (DC050, DC100, DC150) that allows `urgent_min_lines` to
 *   `urgent_max_lines` urgent exam lines on the bill.
 * - `service`: any other charge (Blood Bank items, bed charges): no delivery time or status.
 */
enum TestItemKind: string
{
    case Exam = 'exam';
    case Consumable = 'consumable';
    case UrgentDelivery = 'urgent_delivery';
    case Service = 'service';

    public function label(): string
    {
        return match ($this) {
            self::Exam => 'Exam',
            self::Consumable => 'Consumable',
            self::UrgentDelivery => 'Urgent Delivery',
            self::Service => 'Service',
        };
    }

    /**
     * Exams have a delivery time and a delivery status.
     */
    public function isExam(): bool
    {
        return $this === self::Exam;
    }

    /**
     * Whether the line is billed only on the Customer Copy, never on a Lab or Non-Lab Copy.
     */
    public function printsOnCustomerCopyOnly(): bool
    {
        return match ($this) {
            self::Consumable, self::UrgentDelivery => true,
            self::Exam, self::Service => false,
        };
    }
}
