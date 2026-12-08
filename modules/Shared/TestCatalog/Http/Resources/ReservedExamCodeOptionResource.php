<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A free reserved code of the Add exam form's code dropdown, e.g. `{"code": "BC100"}`.
 *
 * @property string $resource
 */
final class ReservedExamCodeOptionResource extends JsonResource
{
    /**
     * @return array{code: string}
     */
    public function toArray(Request $request): array
    {
        return ['code' => $this->resource];
    }
}
