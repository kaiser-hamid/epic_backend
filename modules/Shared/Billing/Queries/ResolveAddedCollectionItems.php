<?php

namespace Modules\Shared\Billing\Queries;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Data\AddedItemsData;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Services\CollectionItemsResolver;
use Modules\Shared\Billing\Services\InfantRule;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Exam Add's Add Vacuette: the needles and tubes the exams being added need (not those already on the bill), the
 * needle picked by the bill's patient's age.
 */
final class ResolveAddedCollectionItems
{
    public function __construct(
        private readonly CollectionItemsResolver $resolver,
        private readonly InfantRule $infantRule,
    ) {}

    /**
     * @return list<array{item: TestItem, quantity: int}>
     *
     * @throws CollectionItemMissing
     */
    public function get(Billing $billing, AddedItemsData $data): array
    {
        $catalog = TestItem::query()->findMany(array_column($data->items, 'testItemId'))->keyBy('id');
        $lines = array_map(
            fn (InvoiceItemData $item): array => ['item' => $catalog[$item->testItemId], 'quantity' => $item->quantity],
            $data->items,
        );
        $patient = $billing->patient;
        $forInfant = $patient !== null && $this->infantRule->applies($patient->age_years, $patient->date_of_birth, CarbonImmutable::today());

        return $this->resolver->resolve($lines, $forInfant);
    }
}
