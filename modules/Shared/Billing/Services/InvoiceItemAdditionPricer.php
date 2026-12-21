<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Contracts\InvoiceLinesChangeHandler;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\DiscountRates;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Data\LineDelivery;
use Modules\Shared\Billing\Data\PricedItemAddition;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Prices exams added to an issued bill (Post Order Exam Add), for both the quote and the save, so they agree.
 *
 * - New lines are billed at today's catalog rate and timed from now (normal or urgent hours).
 * - On a bill whose policy needs no approval they take the bill's discount: a group-rate policy's rates as
 *   snapshotted on the bill (or the item's own rate), a custom discount's percent (the typed %, else the share the
 *   typed amount was of the tests it reached). That is final.
 * - On a bill whose policy needs approval they take General Patient's rates as they are now
 *   (`DiscountPolicy::general()`), and that discount waits for the cash in-charge (`requiresApproval`); the totals
 *   already include it, as a new bill's pending discount does. A bill without a policy (billed before every bill had
 *   one) takes General Patient's rates too, final. Without an active General Patient they are added at full price.
 * - Needles, tubes and the urgent delivery item are never discounted.
 * - The bill's active lines are kept exactly as they are; the new lines take the cut that floors the whole bill to
 *   10 taka, so nothing the bill already gave is taken back (a bill billed at 570 tk for 575, plus a 125 tk exam, is
 *   690 tk, not 700).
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
        $general = $discount === null || $discount->approval !== null ? DiscountPolicy::general() : null;
        $generalRates = $general?->rates();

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
            $shares[] = $generalRates === null ? $this->share($discount, $line, $billing) : $this->calculator->percentOf($line->amount(), $line->policyRateBp($generalRates));
        }

        $existingNet = array_sum(array_map(fn (BillingItem $item): int => $item->net_amount, $existing));
        $requested = array_sum($shares);

        return new PricedItemAddition(
            billing: $billing,
            existing: $existing,
            newLines: $newLines,
            testItems: $testItems,
            deliveries: $deliveries,
            addedTotals: $this->calculator->withPolicyDiscounts($newLines, $shares, $existingNet),
            requestedDiscountAmount: $requested,
            requiresApproval: $discount?->approval !== null && $requested > 0,
            discountName: $general === null ? $discount?->name : $general->name,
            urgentDeliveryMismatch: $this->urgentDeliveryRule->mismatch($urgentLines),
            billedAt: $billedAt,
        );
    }

    /**
     * The new line's policy discount at the bill's own discount (one that needs no approval).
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
     * The test types whose record is opened only with a new bill (Blood Bank); a handler whose record follows the bill's
     * lines (`InvoiceLinesChangeHandler`, Lab) takes added lines too.
     *
     * @return list<TestType>
     */
    private function recordTestTypes(): array
    {
        $testTypes = [];

        foreach ($this->testTypeHandlers as $handler) {
            if (! $handler instanceof InvoiceLinesChangeHandler) {
                $testTypes = [...$testTypes, ...$handler->testTypes()];
            }
        }

        return $testTypes;
    }
}
