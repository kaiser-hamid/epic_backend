<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Data\LookupDiscountReferencesData;
use Modules\Shared\Billing\Http\Resources\DiscountReferenceResource;
use Modules\Shared\Billing\Queries\LookupDiscountReferences;

final class DiscountReferenceController
{
    public function __construct(private readonly LookupDiscountReferences $lookupDiscountReferences) {}

    public function lookup(LookupDiscountReferencesData $data): AnonymousResourceCollection
    {
        return DiscountReferenceResource::collection($this->lookupDiscountReferences->get($data));
    }
}
