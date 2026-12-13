<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\DiscountRates;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Data\LineDelivery;
use Modules\Shared\Billing\Data\PricedItemAddition;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Prices exams added to an issued bill (Post Order Exam Add), for both the quote and the save, so they agree.
 *
 * - New lines are billed at today's catalog rate and timed from now (normal or urgent hours).
 * - They take the bill's discount: a group-rate policy's rates as snapshotted on the bill (or the item's own rate), a
 *   custom discount's percent (the typed %, else the share the typed amount was of the tests it reached). A bill
 *   without a discount adds them at full price. Needles, tubes and the urgent delivery item are never discounted.
 * - The existing active lines keep their own policy discount; the 10-taka floor is redone over the whole bill.
 * - The new lines' discount needs approval when the bill's policy does (`requiresApproval`); the totals already
 *   include it, as a new bill's pending discount does.
 * - The urgent rule is checked over the whole bill.
 *
 * Refused (validation): a test or service already active on the bill, one listed twice, and an item whose module opens
 * its own record from the bill (a Blood Bank item): that record is opened with the bill, never added to it later.
 */
final class InvoiceItemAdditionPricer
{
    /**
     * @param  iterable<InvoiceTestTypeHandler>  $testTypeHandlers
     */
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly InvoicePricer $invoicePricer,
        private readonly LineDeliveryTime $lineDeliveryTime,
        private readonly UrgentDeliveryRule $urgentDeliveryRule,
        private readonly iterable $testTypeHandlers,
    ) {}

    /**
     * @param  Billing  $billing  with `items.testItem` (trashed included) and `discount` loaded
     * @param  list<InvoiceItemData>  $items
     *
     * @throws ValidationException
     */
    public function price(Billing $billing, array $items): PricedItemAddition
    {
        /** @var list<BillingItem> $existing */
        $existing = $billing->activeItems()->values()->all();
        $catalog = TestItem::query()->with('department')->findMany(array_column($items, 'testItemId'))->keyBy('id');
        $billedAt = now()->toImmutable();
        $discount = $billing->discount;

        $testItems = [];
        $newLines = [];
        $deliveries = [];
        $shares = [];
        $urgentLines = array_map(
            fn (BillingItem $item): array => ['item' => $item->testItem, 'status' => $item->delivery_status],
            $existing,
        );

        foreach ($items as $index => $item) {
            $testItem = $catalog[$item->testItemId];
            $this->ensureAddable($index, $item, $testItem, $existing, $testItems);

            $status = $testItem->kind->isExam() ? $item->deliveryStatus : null;
            $testItems[$testItem->id] = $testItem;
            $deliveries[$testItem->id] = new LineDelivery($status, $this->lineDeliveryTime->for($testItem, $status, $billedAt));
            $urgentLines[] = ['item' => $testItem, 'status' => $status];
            $line = new BillLineInput(
                testItemId: $testItem->id,
                quantity: $item->quantity,
                rate: $testItem->rate,
                kind: $testItem->kind,
                discountGroup: $testItem->discount_group,
                itemDiscountRateBp: $testItem->kind === TestItemKind::Consumable ? 0 : $testItem->discount_rate_bp,
                discountNotAllowed: $testItem->discount_not_allowed,
            );
            $newLines[] = $line;
            $shares[] = $this->share($discount, $line, $billing);
        }

        $existingLines = array_map(fn (BillingItem $item): BillLineInput => new BillLineInput(
            testItemId: $item->test_item_id,
            quantity: $item->quantity,
            rate: $item->rate,
            kind: $item->item_kind,
            discountGroup: $item->discount_group,
            discountNotAllowed: $item->discount_not_allowed,
        ), $existing);
        $existingShares = array_map(fn (BillingItem $item): int => $item->discount_amount - $item->rounding_discount_amount, $existing);
        $requested = array_sum($shares);

        return new PricedItemAddition(
            billing: $billing,
            existing: $existing,
            newLines: $newLines,
            testItems: $testItems,
            deliveries: $deliveries,
            totals: $this->calculator->withPolicyDiscounts([...$existingLines, ...$newLines], [...$existingShares, ...$shares]),
            requestedDiscountAmount: $requested,
            requiresApproval: $discount?->approval !== null && $requested > 0,
            urgentDeliveryMismatch: $this->urgentDeliveryRule->mismatch($urgentLines),
            billedAt: $billedAt,
        );
    }

    /**
     * The new line's policy discount at the bill's discount.
     */
    private function share(?BillingDiscount $discount, BillLineInput $line, Billing $billing): int
    {
        if ($discount === null) {
            return 0;
        }

        if ($this->isCustom($discount)) {
            return $line->takesCustomDiscount() ? $this->calculator->percentOf($line->amount(), $this->customRateBp($discount, $billing)) : 0;
        }

        return $this->calculator->percentOf($line->amount(), $line->policyRateBp(new DiscountRates($discount->rates ?? [])));
    }

    private function isCustom(BillingDiscount $discount): bool
    {
        return $discount->custom_rate_bp !== null
            || ($discount->discountPolicy()->withTrashed()->value('is_custom') ?? false);
    }

    /**
     * The typed %, else the share the typed amount was of the bill's own tests and services that a custom discount
     * reaches (cancelled ones included: the amount was typed over them).
     */
    private function customRateBp(BillingDiscount $discount, Billing $billing): int
    {
        if ($discount->custom_rate_bp !== null) {
            return $discount->custom_rate_bp;
        }

        $base = $billing->items
            ->filter(fn (BillingItem $item): bool => $item->added_in_change_id === null
                && in_array($item->item_kind, [TestItemKind::Exam, TestItemKind::Service], true)
                && ! $item->discount_not_allowed)
            ->sum('amount');

        return $this->calculator->rateOf((int) $discount->requested_amount, (int) $base);
    }

    /**
     * @param  list<BillingItem>  $existing
     * @param  array<int, TestItem>  $added  the items of the lines before this one
     *
     * @throws ValidationException
     */
    private function ensureAddable(int $index, InvoiceItemData $item, TestItem $testItem, array $existing, array $added): void
    {
        $this->invoicePricer->ensureBillable($index, $item, $testItem);
        $field = "items.{$index}.test_item_id";

        if (isset($added[$testItem->id])) {
            throw ValidationException::withMessages([$field => "{$testItem->name} is listed twice."]);
        }

        if ($testItem->kind !== TestItemKind::Consumable) {
            foreach ($existing as $line) {
                if ($line->test_item_id === $testItem->id) {
                    throw ValidationException::withMessages([$field => "{$testItem->name} is already on this invoice."]);
                }
            }
        }

        if ($testItem->opensRecord() && in_array($testItem->testType(), $this->recordTestTypes(), true)) {
            throw ValidationException::withMessages([
                $field => "{$testItem->name} opens a {$testItem->testType()->label()} record, which is opened only with a new bill.",
            ]);
        }
    }

    /**
     * @return list<TestType>
     */
    private function recordTestTypes(): array
    {
        $testTypes = [];

        foreach ($this->testTypeHandlers as $handler) {
            $testTypes[] = $handler->testType();
        }

        return $testTypes;
    }
}
