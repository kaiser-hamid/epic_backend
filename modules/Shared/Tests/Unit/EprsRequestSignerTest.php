<?php

use Modules\Shared\Billing\Services\EprsRequestSigner;

it('signs requests exactly as EPRS verifies them', function (string $method, string $path, string $body, string $signature) {
    $signer = new EprsRequestSigner('example-shared-secret');

    expect($signer->sign($method, $path, 1796198400, $body))->toBe($signature);
})->with([
    'batch status' => ['POST', '/api/v1/invoices/statuses', '{"invoice_nos":["INV-2026-000123"]}', 'bf6556007362f41dee53dce0159314a0d2f4b5627ba9a014337b47f2eb85432a'],
    'invoice status, no body' => ['GET', '/api/v1/invoices/INV-2026-000123', '', '2f907bddc03c08574da102c5650f7c62ee305d7c2bcbe76b2d05c6abdcae2249'],
]);
