<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Billing\Enums\DiscountMemberList;
use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The code is not an active member of the discount policy's list (`sh_discount_members`). 404 on the lookup, 422 on
 * the bill.
 */
final class DiscountMemberNotFound extends DomainException
{
    public function __construct(DiscountMemberList $list, private readonly int $httpStatus = 422)
    {
        parent::__construct(sprintf('No active entry with this %s.', mb_strtolower($list->codeLabel())));
    }

    public function errorCode(): string
    {
        return 'DISCOUNT_MEMBER_NOT_FOUND';
    }

    public function status(): int
    {
        return $this->httpStatus;
    }
}
