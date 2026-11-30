<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * An online bill was printed before the gateway reported it fully paid. Only cash bills print with a due.
 */
final class OnlinePaymentIncomplete extends DomainException
{
    public function __construct(private readonly int $paidAmount, private readonly int $dueAmount)
    {
        parent::__construct(sprintf(
            '%s paid, %s due. Online invoices cannot be printed with a due amount.',
            self::taka($paidAmount),
            self::taka($dueAmount),
        ));
    }

    public function errorCode(): string
    {
        return 'ONLINE_PAYMENT_INCOMPLETE';
    }

    /**
     * @return array{paid_amount: int, due_amount: int}
     */
    public function context(): array
    {
        return ['paid_amount' => $this->paidAmount, 'due_amount' => $this->dueAmount];
    }

    private static function taka(int $paisa): string
    {
        return number_format($paisa / 100, $paisa % 100 === 0 ? 0 : 2);
    }
}
