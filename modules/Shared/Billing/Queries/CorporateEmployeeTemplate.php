<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Services\CorporateEmployeeSheet;

/**
 * The employee sheet template for a company (Download template): a temporary `.xlsx` the response deletes once sent.
 */
final class CorporateEmployeeTemplate
{
    public function __construct(private readonly CorporateEmployeeSheet $sheet) {}

    public function get(Corporate $corporate): string
    {
        return $this->sheet->template($corporate);
    }
}
