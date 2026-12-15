<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Data\HealthPackageTotals;
use Modules\Shared\Billing\Data\QuoteHealthPackageData;
use Modules\Shared\Billing\Services\HealthPackageComposition;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * The health package form's live totals at today's rates, for the items as they are on the form. Nothing is checked
 * but the items existing: saving checks the rest (`HealthPackageComposition`).
 */
final class QuoteHealthPackage
{
    public function __construct(private readonly HealthPackageComposition $composition) {}

    /**
     * @return array{lines: list<array{item: TestItem, quantity: int}>, totals: HealthPackageTotals}
     */
    public function get(QuoteHealthPackageData $data): array
    {
        $lines = $this->composition->lines($data->items);

        return ['lines' => $lines, 'totals' => HealthPackageTotals::of($lines, $data->packagePrice)];
    }
}
