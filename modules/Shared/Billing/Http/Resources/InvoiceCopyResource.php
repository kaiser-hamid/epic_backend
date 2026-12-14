<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The copies a bill prints (`ListInvoiceCopies`): each `key` (sent back as `copies[]` to print or preview it),
 * `title` (Customer Copy, Lab Copy, Non-Lab Copy), `department` (null on the Customer Copy) and `tests`.
 *
 * @property list<array{key: string, title: string, department: string|null, tests: list<string>}> $resource
 */
final class InvoiceCopyResource extends JsonResource
{
    /**
     * @return list<array{key: string, title: string, department: string|null, tests: list<string>}>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
