<?php

namespace Modules\Shared\Billing\Queries;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Data\CollectionItemsData;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Services\CollectionItemsResolver;
use Modules\Shared\Billing\Services\InfantRule;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * The form's Add Vacuette: the needles and containers the bill's tests need, for the form to put on the bill so the
 * total shows them. Nothing is saved; saving checks the bill carries exactly these (`CreateInvoice`).
 */
final class ResolveCollectionItems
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
    public function get(CollectionItemsData $data): array
    {
        $catalog = TestItem::query()->findMany(array_column($data->items, 'testItemId'))->keyBy('id');

        $lines = array_map(
            fn (InvoiceItemData $item): array => ['item' => $catalog[$item->testItemId], 'quantity' => $item->quantity],
            $data->items,
        );

        return $this->resolver->resolve($lines, $this->forInfant($data));
    }

    private function forInfant(CollectionItemsData $data): bool
    {
        $today = CarbonImmutable::today();
        $patient = $data->patientId === null ? null : PatientMaster::query()->find($data->patientId);

        return $patient === null
            ? $this->infantRule->applies($data->patientAgeYears, $data->patientDateOfBirth, $today)
            : $this->infantRule->applies($patient->age_years, $patient->date_of_birth, $today);
    }
}
