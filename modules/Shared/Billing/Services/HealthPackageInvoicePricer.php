<?php

namespace Modules\Shared\Billing\Services;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\LineDelivery;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Exceptions\HealthPackageNotBillable;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\CorporateCheckupGroupItem;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\Billing\Models\HealthPackageItem;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Prices a Health Package Entry bill from its package (`price()`), and a Corp. Pre-health Entry bill from the
 * employee's exam group the same way (`priceGroup()`): the package's exams, then its needle and tubes, as they were
 * saved with it (whatever the patient's age), each at today's catalog rate. The patient pays the package price exactly
 * (no floor to 10 taka); the rest of the total is the discount, shared by the exam lines in proportion to their
 * amounts (`ProportionalDiscountAllocator`), while needles and tubes keep their full rate. No discount policy, item
 * discount or Discount Not Allowed applies. The bill's patient type is the internal Health Package (Corporate
 * Checkup for a group).
 *
 * Every exam line is ready the package's delivery hours after billing, which is also the bill's delivery time unless
 * the cashier picked another; no line is urgent.
 *
 * Refused (`HEALTH_PACKAGE_NOT_BILLABLE`) when the package is inactive, an item of it is no longer active in the
 * catalog, its price is above what its items cost today, or its discount is more than its exams cost (the price is
 * below its needles and tubes).
 */
final class HealthPackageInvoicePricer
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly ProportionalDiscountAllocator $allocator,
    ) {}

    /**
     * @param  CarbonImmutable|null  $deliveryAt  the bill's delivery time the cashier picked, if any
     *
     * @throws HealthPackageNotBillable
     */
    public function price(HealthPackage $package, ?CarbonImmutable $deliveryAt = null): PricedInvoice
    {
        $package->loadMissing(['items.testItem.department']);

        return $this->priceItems(
            $package->name,
            $package->is_active,
            $package->items->all(),
            $package->package_price,
            $package->delivery_hours,
            PatientType::HealthPackage,
            $deliveryAt,
        );
    }

    /**
     * A corporate checkup exam group, priced like a package.
     *
     * @param  CarbonImmutable|null  $deliveryAt  the bill's delivery time the cashier picked, if any
     *
     * @throws HealthPackageNotBillable
     */
    public function priceGroup(CorporateCheckupGroup $group, ?CarbonImmutable $deliveryAt = null): PricedInvoice
    {
        $group->loadMissing(['items.testItem.department']);

        return $this->priceItems(
            $group->name,
            $group->is_active && ! $group->trashed(),
            $group->items->all(),
            $group->package_price,
            $group->delivery_hours,
            PatientType::CorporateCheckup,
            $deliveryAt,
        );
    }

    /**
     * @param  list<HealthPackageItem|CorporateCheckupGroupItem>  $items
     *
     * @throws HealthPackageNotBillable
     */
    private function priceItems(
        string $name,
        bool $isActive,
        array $items,
        int $price,
        int $deliveryHours,
        PatientType $patientType,
        ?CarbonImmutable $deliveryAt,
    ): PricedInvoice {
        if (! $isActive) {
            throw new HealthPackageNotBillable("{$name} is inactive.");
        }

        $billedAt = now()->toImmutable();
        $examsDeliveryAt = $billedAt->addHours($deliveryHours);

        $testItems = [];
        $lines = [];
        $deliveries = [];

        foreach ($items as $packageItem) {
            $testItem = $this->billableItem($packageItem);
            $isExam = $testItem->kind->isExam();

            $testItems[$testItem->id] = $testItem;
            $deliveries[$testItem->id] = $isExam
                ? new LineDelivery(DeliveryStatus::Normal, $examsDeliveryAt)
                : new LineDelivery(null, null);
            $lines[] = new BillLineInput(
                testItemId: $testItem->id,
                quantity: $packageItem->quantity,
                rate: $testItem->rate,
                kind: $testItem->kind,
                discountGroup: $testItem->discount_group,
                itemDiscountRateBp: 0,
                discountNotAllowed: $testItem->discount_not_allowed,
            );
        }

        return new PricedInvoice(
            testItems: $testItems,
            patientType: $patientType,
            discountPolicy: null,
            totals: $this->calculator->exact($lines, $this->discounts($name, $price, $lines)),
            deliveries: $deliveries,
            billedAt: $billedAt,
            defaultDeliveryAt: $examsDeliveryAt,
            deliveryAt: $deliveryAt ?? $examsDeliveryAt,
            urgentDeliveryMismatch: null,
        );
    }

    /**
     * @throws HealthPackageNotBillable
     */
    private function billableItem(HealthPackageItem|CorporateCheckupGroupItem $packageItem): TestItem
    {
        $testItem = $packageItem->testItem;

        if (! $testItem->is_active || $testItem->trashed()) {
            throw new HealthPackageNotBillable("{$testItem->name} is no longer active in the catalog, so this can't be billed until it is updated.");
        }

        return $testItem;
    }

    /**
     * Each line's share of the discount (total today − price): the exams' in proportion to their amounts,
     * the needles' and tubes' none.
     *
     * @param  list<BillLineInput>  $lines
     * @return list<int>
     *
     * @throws HealthPackageNotBillable
     */
    private function discounts(string $name, int $price, array $lines): array
    {
        $total = array_sum(array_map(fn (BillLineInput $line): int => $line->amount(), $lines));
        $discount = $total - $price;

        if ($discount < 0) {
            throw new HealthPackageNotBillable(sprintf(
                '%s costs %s tk today, less than its price; it can\'t be billed until its price is updated.',
                $name,
                number_format($total / 100, 2),
            ));
        }

        $examAmounts = array_map(fn (BillLineInput $line): int => $line->kind->isExam() ? $line->amount() : 0, $lines);
        $shares = $this->allocator->allocate($discount, $examAmounts, $examAmounts);

        if (array_sum($shares) < $discount) {
            throw new HealthPackageNotBillable("{$name} is priced below its needles and tubes; it can't be billed until its price is updated.");
        }

        return $shares;
    }
}
