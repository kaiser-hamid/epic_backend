<?php

use Modules\Shared\Billing\Services\ProportionalDiscountAllocator;

it('shares in whole taka by weight, the leftover taka to the first lines and the paisa to the first', function () {
    // 100.50 tk over 1 : 1 : 1 is 33 tk each, the leftover 1 tk and the 50 paisa to the first line.
    expect((new ProportionalDiscountAllocator)->allocate(10050, [100, 100, 100], [10000, 10000, 10000]))
        ->toBe([3450, 3300, 3300]);
});

it('gives nothing to a line without weight unless the others run out of room', function () {
    $allocator = new ProportionalDiscountAllocator;

    expect($allocator->allocate(6000, [60000, 0, 40000], [60000, 10000, 40000]))->toBe([3600, 0, 2400])
        ->and($allocator->allocate(12000, [50, 50, 0], [5000, 8000, 10000]))->toBe([5000, 7000, 0])
        ->and($allocator->allocate(15000, [50, 50, 0], [5000, 8000, 10000]))->toBe([5000, 8000, 2000]);
});

it('shares no more than the caps allow', function () {
    expect((new ProportionalDiscountAllocator)->allocate(20000, [1, 1], [5000, 5000]))->toBe([5000, 5000]);
});
