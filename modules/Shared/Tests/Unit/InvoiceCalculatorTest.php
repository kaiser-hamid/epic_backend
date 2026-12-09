<?php

use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\DiscountRates;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\Billing\Services\InvoiceCalculator;
use Modules\Shared\Billing\Services\ProportionalDiscountAllocator;
use Modules\Shared\Billing\Services\RoundingDiscountAllocator;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\TestItemKind;

function calculator(): InvoiceCalculator
{
    return new InvoiceCalculator(new RoundingDiscountAllocator, new ProportionalDiscountAllocator);
}

/**
 * @param  list<PricedLine>  $lines
 * @return list<int>
 */
function roundingShares(array $lines): array
{
    return array_map(fn (PricedLine $line): int => $line->roundingDiscountAmount, $lines);
}

it('floors the payable to 10 taka and adds the cut-off to the line discount, recalculating its rate', function () {
    $totals = calculator()->calculate(
        [new BillLineInput(1, 1, 136300, discountGroup: DiscountGroup::PathologyRegular)],
        new DiscountRates(['pathology_regular' => 2500]),
    );

    expect($totals->subtotalAmount)->toBe(136300)
        ->and($totals->policyDiscountAmount)->toBe(34075)
        ->and($totals->roundingDiscountAmount)->toBe(225)
        ->and($totals->discountAmount)->toBe(34300)
        ->and($totals->amount)->toBe(102000)
        ->and($totals->lines[0]->discountAmount)->toBe(34300)
        ->and($totals->lines[0]->discountRateBp)->toBe(2517)
        ->and($totals->lines[0]->netAmount)->toBe(102000);
});

it('floors the payable on every bill, also without a discount policy', function (int $rate, int $payable, ?int $rateBp) {
    $totals = calculator()->calculate([new BillLineInput(1, 1, $rate)], null);

    expect($totals->amount)->toBe($payable)
        ->and($totals->lines[0]->discountAmount)->toBe($rate - $payable)
        ->and($totals->lines[0]->discountRateBp)->toBe($rateBp);
})->with([
    'Tk 1,022' => [102200, 102000, 20],
    'Tk 1,020.50' => [102050, 102000, 5],
    'already a round figure' => [102000, 102000, null],
]);

it('shares the cut-off equally among the exam lines in whole taka, the first line taking the remainder and the paisa', function () {
    $totals = calculator()->calculate([
        new BillLineInput(1, 1, 50000),
        new BillLineInput(2, 1, 5000, kind: TestItemKind::UrgentDelivery),
        new BillLineInput(3, 1, 50340),
    ], null);

    expect(roundingShares($totals->lines))->toBe([240, 0, 100])
        ->and($totals->amount)->toBe(105000)
        ->and($totals->discountAmount)->toBe(340);
});

it('gives the cut-off to a service line when the bill has no exam left to discount', function () {
    $totals = calculator()->calculate([
        new BillLineInput(1, 1, 50000, discountGroup: DiscountGroup::PathologyRegular),
        new BillLineInput(2, 1, 10700, kind: TestItemKind::Service),
    ], new DiscountRates(['pathology_regular' => 10000]));

    expect(roundingShares($totals->lines))->toBe([0, 700])
        ->and($totals->amount)->toBe(10000);
});

it('passes on what an exam line can\'t take without going below 0 net', function () {
    $totals = calculator()->calculate([
        new BillLineInput(1, 1, 200),
        new BillLineInput(2, 1, 100700),
    ], null);

    expect(roundingShares($totals->lines))->toBe([200, 700])
        ->and($totals->lines[0]->netAmount)->toBe(0)
        ->and($totals->amount)->toBe(100000);
});

it('gives each line its group\'s rate, 0 for a group the policy leaves out or an item without a group, and the item\'s own rate over both', function () {
    $totals = calculator()->calculate([
        new BillLineInput(1, 2, 50000, discountGroup: DiscountGroup::PathologyRegular),
        new BillLineInput(2, 1, 100000, discountGroup: DiscountGroup::CtMri),
        new BillLineInput(3, 1, 100000, discountGroup: DiscountGroup::Vaccination),
        new BillLineInput(4, 1, 100000),
        new BillLineInput(5, 1, 100000, discountGroup: DiscountGroup::PathologyRegular, itemDiscountRateBp: 1000),
        new BillLineInput(6, 1, 60000, discountGroup: DiscountGroup::PathologyRegular, itemDiscountRateBp: 0),
    ], new DiscountRates(['pathology_regular' => 2500, 'ct_mri' => 2000]));

    expect(array_map(fn (PricedLine $line): array => [$line->discountRateBp, $line->discountAmount], $totals->lines))
        ->toBe([[2500, 25000], [2000, 20000], [0, 0], [0, 0], [1000, 10000], [0, 0]])
        ->and($totals->discountAmount)->toBe(55000);
});

it('ignores the item\'s own rate when the bill has no discount policy', function () {
    $totals = calculator()->calculate([new BillLineInput(1, 1, 100000, discountGroup: DiscountGroup::PathologyRegular, itemDiscountRateBp: 1000)], null);

    expect($totals->lines[0]->discountRateBp)->toBeNull()
        ->and($totals->discountAmount)->toBe(0);
});

it('never discounts a Discount Not Allowed line, by its group\'s rate, a custom discount or the rounding cut-off', function () {
    $notAllowed = new BillLineInput(1, 1, 100350, discountGroup: DiscountGroup::PathologyRegular, itemDiscountRateBp: 0, discountNotAllowed: true);
    $exam = new BillLineInput(2, 1, 50000, discountGroup: DiscountGroup::PathologyRegular);

    $groupRates = calculator()->calculate([$notAllowed, $exam], new DiscountRates(['pathology_regular' => 1000]));
    $custom = calculator()->calculate([$notAllowed, $exam], null, 10000);

    expect([$groupRates->lines[0]->discountAmount, $custom->lines[0]->discountAmount])->toBe([0, 0])
        ->and(roundingShares($groupRates->lines))->toBe([0, 350])
        ->and($groupRates->amount)->toBe(145000)
        ->and($custom->lines[1]->discountAmount)->toBe(10350);
});

it('leaves a bill of Discount Not Allowed lines only unrounded', function () {
    $totals = calculator()->calculate([new BillLineInput(1, 1, 196340, itemDiscountRateBp: 0, discountNotAllowed: true)], null);

    expect($totals->amount)->toBe(196340)
        ->and($totals->discountAmount)->toBe(0)
        ->and($totals->roundingDiscountAmount)->toBe(0);
});
