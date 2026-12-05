<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\DiscountRates;
use Modules\Shared\Billing\Data\InvoiceTotals;
use Modules\Shared\Billing\Data\PricedLine;

/**
 * The bill arithmetic, in integer paisa. The quote and the save both run it on catalog values, so the client never
 * sends an amount.
 *
 * With a discount policy, every line is discounted at the item's own rate when it has one (0 = never discounted),
 * else at the policy's rate for the line's discount group (0 when the item has no group or the policy no rate for
 * it); without a policy nothing is discounted, whatever the item says. Each line's discount is rounded half up to
 * the paisa.
 *
 * The payable is then floored to the 10 taka below on every bill (1,963.40 → 1,960), and the cut-off becomes extra
 * discount on the lines (`RoundingDiscountAllocator`), so the line discounts always add up to the bill's. A line's
 * rate becomes its effective one: 25 % on 1,000 plus a 2 tk share shows 25.20 %.
 */
final class InvoiceCalculator
{
    private const int BASIS_POINTS = 10_000;

    private const int ROUND_TO_PAISA = 1_000;

    public function __construct(private readonly RoundingDiscountAllocator $roundingAllocator) {}

    /**
     * @param  list<BillLineInput>  $lines
     */
    public function calculate(array $lines, ?DiscountRates $rates): InvoiceTotals
    {
        $policyRates = [];
        $policyDiscounts = [];
        $nets = [];

        foreach ($lines as $index => $line) {
            $amount = $line->rate * $line->quantity;
            $policyRates[$index] = $rates === null ? null : ($line->itemDiscountRateBp ?? $rates->for($line->discountGroup));
            $policyDiscounts[$index] = $policyRates[$index] === null ? 0 : $this->percentOf($amount, $policyRates[$index]);
            $nets[$index] = ['kind' => $line->kind, 'net' => $amount - $policyDiscounts[$index]];
        }

        $net = array_sum(array_column($nets, 'net'));
        $payable = intdiv($net, self::ROUND_TO_PAISA) * self::ROUND_TO_PAISA;
        $roundingShares = $this->roundingAllocator->allocate($nets, $net - $payable);

        $pricedLines = [];

        foreach ($lines as $index => $line) {
            $pricedLines[] = $this->line($line, $policyRates[$index], $policyDiscounts[$index], $roundingShares[$index]);
        }

        $subtotal = array_sum(array_map(fn (PricedLine $line): int => $line->amount, $pricedLines));
        $policyDiscount = array_sum($policyDiscounts);

        return new InvoiceTotals(
            lines: $pricedLines,
            subtotalAmount: $subtotal,
            discountAmount: $subtotal - $payable,
            policyDiscountAmount: $policyDiscount,
            roundingDiscountAmount: $net - $payable,
            amount: $payable,
        );
    }

    private function line(BillLineInput $line, ?int $policyRateBp, int $policyDiscount, int $roundingShare): PricedLine
    {
        $amount = $line->rate * $line->quantity;
        $discount = $policyDiscount + $roundingShare;

        return new PricedLine(
            testItemId: $line->testItemId,
            quantity: $line->quantity,
            rate: $line->rate,
            amount: $amount,
            kind: $line->kind,
            discountGroup: $line->discountGroup,
            discountRateBp: $discount > 0 && $amount > 0 ? $this->rateOf($discount, $amount) : $policyRateBp,
            discountAmount: $discount,
            roundingDiscountAmount: $roundingShare,
            netAmount: $amount - $discount,
        );
    }

    /**
     * `$rateBp` of `$amount`, half up to the paisa.
     */
    private function percentOf(int $amount, int $rateBp): int
    {
        return intdiv($amount * $rateBp + self::BASIS_POINTS / 2, self::BASIS_POINTS);
    }

    /**
     * What share of `$amount` `$discount` is, in basis points, half up.
     */
    private function rateOf(int $discount, int $amount): int
    {
        return intdiv(2 * $discount * self::BASIS_POINTS + $amount, 2 * $amount);
    }
}
