<?php

use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\DiscountRates;
use Modules\Shared\Billing\Services\InvoiceCalculator;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;

it('discounts each line, then drops the paisa and rounds the payable up to the next 10 taka', function () {
    $totals = (new InvoiceCalculator)->calculate(
        [new BillLineInput(1, 1, 136300, DiscountGroup::PathologyRegular)],
        new DiscountRates(['pathology_regular' => 2500]),
    );

    expect($totals->subtotalAmount)->toBe(136300)
        ->and($totals->discountAmount)->toBe(34075)
        ->and($totals->roundingAmount)->toBe(775)
        ->and($totals->amount)->toBe(103000);
});

it('rounds the payable on every bill, down when only paisa are left over a round figure', function (int $rate, int $payable) {
    expect((new InvoiceCalculator)->calculate([new BillLineInput(1, 1, $rate)], null)->amount)->toBe($payable);
})->with([
    'no discount, Tk 1,022' => [102200, 103000],
    'Tk 1,020.50 left' => [102050, 102000],
    'already a round figure' => [102000, 102000],
]);

it('gives each line its group\'s rate, 0 for a group the policy leaves out or an item without a group, and the item\'s own rate over both', function () {
    $totals = (new InvoiceCalculator)->calculate([
        new BillLineInput(1, 2, 50000, DiscountGroup::PathologyRegular),
        new BillLineInput(2, 1, 100000, DiscountGroup::CtMri),
        new BillLineInput(3, 1, 100000, DiscountGroup::Vaccination),
        new BillLineInput(4, 1, 100000),
        new BillLineInput(5, 1, 100000, DiscountGroup::PathologyRegular, itemDiscountRateBp: 1000),
        new BillLineInput(6, 1, 60000, DiscountGroup::PathologyRegular, itemDiscountRateBp: 0),
    ], new DiscountRates(['pathology_regular' => 2500, 'ct_mri' => 2000]));

    expect(array_map(fn ($line) => [$line->discountRateBp, $line->discountAmount], $totals->lines))
        ->toBe([[2500, 25000], [2000, 20000], [0, 0], [0, 0], [1000, 10000], [0, 0]])
        ->and($totals->discountAmount)->toBe(55000);
});

it('ignores the item\'s own rate when the bill has no discount policy', function () {
    $totals = (new InvoiceCalculator)->calculate([new BillLineInput(1, 1, 100000, DiscountGroup::PathologyRegular, itemDiscountRateBp: 1000)], null);

    expect($totals->lines[0]->discountRateBp)->toBeNull()
        ->and($totals->discountAmount)->toBe(0);
});
