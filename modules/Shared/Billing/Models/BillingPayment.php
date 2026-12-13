<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\PaymentMethod;

/**
 * One amount received on a bill (the payment ledger). The bill's `paid_amount` is the sum of its payments.
 * `received_by` is null when the minute sync recorded an online payment. Never updated or deleted.
 */
#[Table('sh_billing_payments')]
#[Fillable([
    'billing_id', 'branch_id', 'kind', 'method', 'amount', 'gateway_transaction_no', 'remarks', 'received_by', 'received_at',
    'idempotency_key', 'billing_change_id',
])]
final class BillingPayment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => BillingPaymentKind::class,
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Billing, $this>
     */
    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class, 'billing_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
