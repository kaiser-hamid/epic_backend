<?php

namespace Modules\Shared\Billing\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\CustomDiscount;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Data\LineDelivery;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Exceptions\DiscountPolicyNotAllowed;
use Modules\Shared\Billing\Exceptions\PatientTypeInactive;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Models\PatientTypeSetting;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Prices a bill from the catalog, for both the live preview and the saved bill, so they always agree: snapshots
 * each item's rate, kind, discount group, discount override, test type and department kind, checks the patient type
 * is offered and the policy is an active one of it, then runs the calculator. Items may be of any test type. Items
 * are expected to exist and be active (validated on the request).
 *
 * A General bill sent without a policy takes General Patient (`DiscountPolicy::GENERAL`), when it is active; other
 * patient types must pick one of their own (checked on save, see `CreateInvoice`).
 *
 * A custom policy takes the discount the cashier typed, as an amount or a % (`custom_discount_amount` or
 * `custom_discount_rate_bp`, one of them); the other is worked out here. Left out, the quote shows no discount yet
 * (saving requires it, see `CreateInvoice`). Other policies refuse a typed discount.
 *
 * It also times each exam line (normal or urgent hours after `billedAt`), proposes the bill's delivery time (the
 * earliest exam line's) unless the user picked one, and checks the urgent lines against the urgent delivery item.
 * Only exam lines may be urgent, and an urgent delivery item is billed once.
 *
 * Needles and containers (`consumable` lines) come from the form's Add Vacuette (`ResolveCollectionItems`) and are
 * priced like any line, but never discounted and with no delivery time. Whether they match the tests is checked on
 * save (`CreateInvoice`), not here, so the quote prices what the form shows.
 */
final class InvoicePricer
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly LineDeliveryTime $lineDeliveryTime,
        private readonly UrgentDeliveryRule $urgentDeliveryRule,
    ) {}

    /**
     * @param  list<InvoiceItemData>  $items
     * @param  CarbonImmutable|null  $deliveryAt  the bill's delivery time the user picked, if any
     *
     * @throws PatientTypeInactive
     * @throws DiscountPolicyNotAllowed
     * @throws ValidationException
     */
    public function price(
        array $items,
        PatientType $patientType,
        ?int $discountPolicyId,
        ?CarbonImmutable $deliveryAt = null,
        ?int $customDiscountAmount = null,
        ?int $customDiscountRateBp = null,
    ): PricedInvoice {
        if (! PatientTypeSetting::isActive($patientType)) {
            throw new PatientTypeInactive;
        }

        $catalog = TestItem::query()->with('department')->findMany(array_column($items, 'testItemId'))->keyBy('id');

        $discountPolicy = $discountPolicyId === null ? $this->defaultPolicy($patientType) : $this->discountPolicy($patientType, $discountPolicyId);
        $billedAt = now()->toImmutable();

        $testItems = [];
        $lines = [];
        $deliveries = [];
        $urgentLines = [];

        foreach ($items as $index => $item) {
            $testItem = $catalog[$item->testItemId];
            $this->ensureBillable($index, $item, $testItem);

            $status = $testItem->kind->isExam() ? $item->deliveryStatus : null;
            $testItems[$item->testItemId] = $testItem;
            $deliveries[$item->testItemId] = new LineDelivery($status, $this->lineDeliveryTime->for($testItem, $status, $billedAt));
            $urgentLines[] = ['item' => $testItem, 'status' => $status];
            $lines[] = new BillLineInput(
                testItemId: $item->testItemId,
                quantity: $item->quantity,
                rate: $testItem->rate,
                kind: $testItem->kind,
                discountGroup: $testItem->discount_group,
                itemDiscountRateBp: $testItem->kind === TestItemKind::Consumable ? 0 : $testItem->discount_rate_bp,
                discountNotAllowed: $testItem->discount_not_allowed,
            );
        }

        $customDiscount = $this->customDiscount($discountPolicy, $lines, $customDiscountAmount, $customDiscountRateBp);
        $defaultDeliveryAt = $this->earliest($deliveries);

        return new PricedInvoice(
            testItems: $testItems,
            patientType: $patientType,
            discountPolicy: $discountPolicy,
            totals: $discountPolicy?->is_custom
                ? $this->calculator->calculate($lines, null, $customDiscount->amount ?? 0)
                : $this->calculator->calculate($lines, $discountPolicy?->rates()),
            deliveries: $deliveries,
            billedAt: $billedAt,
            defaultDeliveryAt: $defaultDeliveryAt,
            deliveryAt: $deliveryAt ?? $defaultDeliveryAt,
            urgentDeliveryMismatch: $this->urgentDeliveryRule->mismatch($urgentLines),
            customDiscount: $customDiscount,
        );
    }

    /**
     * The custom discount the cashier typed, resolved against the lines it reaches; null when none was typed.
     *
     * @param  list<BillLineInput>  $lines
     *
     * @throws ValidationException
     */
    private function customDiscount(?DiscountPolicy $policy, array $lines, ?int $amount, ?int $rateBp): ?CustomDiscount
    {
        if ($amount === null && $rateBp === null) {
            return null;
        }

        $field = $amount === null ? 'custom_discount_rate_bp' : 'custom_discount_amount';

        if ($policy === null || ! $policy->is_custom) {
            throw ValidationException::withMessages([$field => 'Only a custom discount takes a typed amount or percent.']);
        }

        $base = array_sum(array_map(fn (BillLineInput $line): int => $line->takesCustomDiscount() ? $line->amount() : 0, $lines));

        if ($amount === null) {
            return new CustomDiscount($this->calculator->percentOf($base, (int) $rateBp), (int) $rateBp, true, $base);
        }

        if ($amount > $base) {
            throw ValidationException::withMessages([
                $field => sprintf('The discount can be at most %s tk, the amount of the tests it covers.', number_format($base / 100, 2)),
            ]);
        }

        return new CustomDiscount($amount, $this->calculator->rateOf($amount, $base), false, $base);
    }

    /**
     * Only exam lines may be urgent; an urgent delivery item is billed once.
     *
     * @throws ValidationException
     */
    public function ensureBillable(int $index, InvoiceItemData $item, TestItem $testItem): void
    {
        if ($item->deliveryStatus === DeliveryStatus::Urgent && ! $testItem->kind->isExam()) {
            throw ValidationException::withMessages([
                "items.{$index}.delivery_status" => "{$testItem->name} is not a test, so it can't be urgent.",
            ]);
        }

        if ($testItem->kind === TestItemKind::UrgentDelivery && $item->quantity > 1) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => "{$testItem->name} is billed once.",
            ]);
        }
    }

    /**
     * @param  array<int, LineDelivery>  $deliveries
     */
    private function earliest(array $deliveries): ?CarbonImmutable
    {
        $earliest = null;

        foreach ($deliveries as $delivery) {
            if ($delivery->deliveryAt !== null && ($earliest === null || $delivery->deliveryAt->lessThan($earliest))) {
                $earliest = $delivery->deliveryAt;
            }
        }

        return $earliest;
    }

    /**
     * The policy a bill sent without one takes: General Patient on a General bill, none otherwise.
     */
    private function defaultPolicy(PatientType $patientType): ?DiscountPolicy
    {
        return $patientType === PatientType::General ? DiscountPolicy::general() : null;
    }

    /**
     * @throws DiscountPolicyNotAllowed
     */
    private function discountPolicy(PatientType $patientType, int $discountPolicyId): DiscountPolicy
    {
        return DiscountPolicy::query()
            ->where('patient_type', $patientType)
            ->where('is_active', true)
            ->find($discountPolicyId)
            ?? throw new DiscountPolicyNotAllowed;
    }
}
