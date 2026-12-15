<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\DiscountRates;
use Modules\Shared\Billing\Data\InvoiceTotals;
use Modules\Shared\Billing\Data\PricedLine;

/**
 * The bill arithmetic, in integer paisa. The quote and the save both run it on catalog values, so the client never
 * sends a line amount.
 *
 * The policy's part of each line's discount comes first:
 *
 * - group rates: a Discount Not Allowed item is never discounted; any other line is discounted at the item's own rate
 *   when it has one, else at the policy's rate for the line's discount group (0 when the item has no group or the
 *   policy no rate for it), half up to the paisa; without a policy nothing is discounted, whatever the item says;
 * - a custom discount (typed on the bill, already resolved to paisa): shared by `ProportionalDiscountAllocator` in
 *   proportion to the amounts of the lines it reaches (`BillLineInput::takesCustomDiscount()`);
 * - given per line (`withPolicyDiscounts`): when the cash in-charge changed a discount on approval.
 *
 * The payable is then floored to the 10 taka below (1,963.40 → 1,960), and the cut-off becomes extra discount on the
 * lines (`RoundingDiscountAllocator`), so the line discounts always add up to the bill's. Discount Not Allowed lines
 * never take it: what the other lines cannot take stays payable, so a bill of such items only is not rounded. A
 * line's rate becomes its effective one: 25 % on 1,000 plus a 2 tk share shows 25.20 %.
 */
final class InvoiceCalculator
{
    private const int BASIS_POINTS = 10_000;

    private const int ROUND_TO_PAISA = 1_000;

    public function __construct(
        private readonly RoundingDiscountAllocator $roundingAllocator,
        private readonly ProportionalDiscountAllocator $proportionalAllocator,
    ) {}

    /**
     * @param  list<BillLineInput>  $lines
     * @param  int|null  $customDiscountAmount  a custom policy's discount in paisa, at most the amount of the lines it reaches
     */
    public function calculate(array $lines, ?DiscountRates $rates, ?int $customDiscountAmount = null): InvoiceTotals
    {
        if ($customDiscountAmount !== null) {
            $amounts = array_map(fn (BillLineInput $line): int => $line->takesCustomDiscount() ? $line->amount() : 0, $lines);

            return $this->withPolicyDiscounts($lines, $this->proportionalAllocator->allocate($customDiscountAmount, $amounts, $amounts));
        }

        $policyRates = [];
        $policyDiscounts = [];

        foreach ($lines as $index => $line) {
            $policyRates[$index] = $rates === null ? null : $line->policyRateBp($rates);
            $policyDiscounts[$index] = $policyRates[$index] === null ? 0 : $this->percentOf($line->amount(), $policyRates[$index]);
        }

        return $this->totals($lines, $policyRates, $policyDiscounts);
    }

    /**
     * The totals of lines whose policy discounts are already known (one per line, in paisa).
     *
     * `$fixedNet` is the payable of the bill's other lines, which are not repriced (an Exam Add, a discount decided
     * on some lines only): the floor to 10 taka then covers the whole bill, but only these lines take the cut-off, so
     * nothing the bill already gave is taken back.
     *
     * @param  list<BillLineInput>  $lines
     * @param  list<int>  $policyDiscounts
     */
    public function withPolicyDiscounts(array $lines, array $policyDiscounts, int $fixedNet = 0): InvoiceTotals
    {
        return $this->totals($lines, array_fill(0, count($lines), null), $policyDiscounts, $fixedNet);
    }

    /**
     * The totals of lines whose discounts are already known, with no floor to 10 taka: a Health Package Entry bill's
     * payable is its package price exactly.
     *
     * @param  list<BillLineInput>  $lines
     * @param  list<int>  $discounts  each line's discount in paisa
     */
    public function exact(array $lines, array $discounts): InvoiceTotals
    {
        return $this->totals($lines, array_fill(0, count($lines), null), $discounts, round: false);
    }

    /**
     * `$rateBp` of `$amount`, half up to the paisa.
     */
    public function percentOf(int $amount, int $rateBp): int
    {
        return intdiv($amount * $rateBp + self::BASIS_POINTS / 2, self::BASIS_POINTS);
    }

    /**
     * What share of `$amount` `$discount` is, in basis points, half up.
     */
    public function rateOf(int $discount, int $amount): int
    {
        return $amount === 0 ? 0 : intdiv(2 * $discount * self::BASIS_POINTS + $amount, 2 * $amount);
    }

    /**
     * @param  list<BillLineInput>  $lines
     * @param  list<int|null>  $policyRates
     * @param  list<int>  $policyDiscounts
     */
    private function totals(array $lines, array $policyRates, array $policyDiscounts, int $fixedNet = 0, bool $round = true): InvoiceTotals
    {
        $nets = [];

        foreach ($lines as $index => $line) {
            $nets[$index] = [
                'kind' => $line->kind,
                'net' => $line->amount() - $policyDiscounts[$index],
                'takes_rounding' => ! $line->discountNotAllowed,
            ];
        }

        $net = array_sum(array_column($nets, 'net'));
        $cutOff = $round ? min(($fixedNet + $net) % self::ROUND_TO_PAISA, $net) : 0;
        $roundingShares = $this->roundingAllocator->allocate($nets, $cutOff);
        $roundingDiscount = array_sum($roundingShares);
        $payable = $net - $roundingDiscount;

        $pricedLines = [];

        foreach ($lines as $index => $line) {
            $pricedLines[] = $this->line($line, $policyRates[$index], $policyDiscounts[$index], $roundingShares[$index]);
        }

        $subtotal = array_sum(array_map(fn (PricedLine $line): int => $line->amount, $pricedLines));

        return new InvoiceTotals(
            lines: $pricedLines,
            subtotalAmount: $subtotal,
            discountAmount: $subtotal - $payable,
            policyDiscountAmount: array_sum($policyDiscounts),
            roundingDiscountAmount: $roundingDiscount,
            amount: $payable,
        );
    }

    private function line(BillLineInput $line, ?int $policyRateBp, int $policyDiscount, int $roundingShare): PricedLine
    {
        $amount = $line->amount();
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
            discountNotAllowed: $line->discountNotAllowed,
        );
    }
}
