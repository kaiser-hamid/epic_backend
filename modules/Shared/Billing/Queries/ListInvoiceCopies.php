<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Services\InvoicePrintBuilder;

/**
 * Money Receipt's copy selection: the copies the bill prints, in print order, each with its key and the tests it
 * lists (the legacy "Print Foil / Department Requisition Slip" table).
 */
final class ListInvoiceCopies
{
    public function __construct(private readonly InvoicePrintBuilder $builder) {}

    /**
     * @return list<array{key: string, title: string, department: string|null, tests: list<string>}>
     */
    public function get(Billing $billing): array
    {
        return $this->builder->availableCopies($billing);
    }
}
