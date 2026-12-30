<?php

use Illuminate\Support\Facades\Route;
use Modules\Lab\Http\Controllers\SampleCollectionController;

/*
| Lab (Pathology) API under `/api/lab`. Permission checks use `can:` and are evaluated in the session's branch; a
| bill's tubes also pass the bill's branch (policies).
*/

Route::prefix('lab')->name('lab.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('sample-collection', [SampleCollectionController::class, 'lookup'])->middleware('can:lab.sample.view')->name('sample-collection.lookup');
    Route::get('samples', [SampleCollectionController::class, 'index'])->middleware('can:lab.sample.view')->name('samples.index');
    Route::get('collected-invoices', [SampleCollectionController::class, 'collectedInvoices'])->middleware('can:lab.sample.view')->name('collected-invoices.index');
    Route::post('orders/{order}/samples/collect', [SampleCollectionController::class, 'collect'])->middleware(['can:collectSamples,order', 'throttle:lab-sample-write'])->name('orders.samples.collect');
    Route::post('orders/{order}/samples/split', [SampleCollectionController::class, 'split'])->middleware(['can:splitSamples,order', 'throttle:lab-sample-write'])->name('orders.samples.split');
    Route::post('orders/{order}/sample-labels', [SampleCollectionController::class, 'printLabels'])->middleware(['can:printSampleLabels,order', 'throttle:lab-sample-write'])->name('orders.sample-labels.store');
});
