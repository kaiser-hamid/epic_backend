<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Modules\Shared\Billing\Data\LookupDiscountMemberData;
use Modules\Shared\Billing\Http\Resources\DiscountMemberResource;
use Modules\Shared\Billing\Queries\LookupDiscountMember;

final class DiscountMemberController
{
    public function __construct(private readonly LookupDiscountMember $lookupDiscountMember) {}

    public function lookup(LookupDiscountMemberData $data): DiscountMemberResource
    {
        return DiscountMemberResource::make($this->lookupDiscountMember->get($data));
    }
}
