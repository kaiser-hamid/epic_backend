<?php

namespace Modules\Lab\Services;

use Modules\Shared\Support\Contracts\TransactionalData;

/**
 * The lab orders, tubes, pages and tests, cleared by `data:reset` with the bills they came from.
 */
final class LabTransactionalData implements TransactionalData
{
    public function tables(): array
    {
        return ['lab_tests', 'lab_reports', 'lab_samples', 'lab_orders'];
    }

    public function afterReset(): void {}
}
