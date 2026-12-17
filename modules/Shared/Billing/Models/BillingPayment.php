<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;

/**
 * One amount received on a bill (the payment ledger). The bill's `paid_amount` is the sum of its payments. An Other
 * Payment names its `provider` and the provider's `transaction_id`, unique per provider. Never updated or deleted.
 */
#[Table('sh_billing_payments')]
#[Fillable([
    'billing_id', 'branch_id', 'kind', 'method', 'amount', 'provider', 'transaction_id', 'remarks', 'received_by', 'received_at',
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
            'provider' => PaymentProvider::class,
            'amount' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    /**
     * Whether a payment already carries this provider's transaction id (ids are unique per provider, not overall).
     * It reads the table, so a second call can answer differently once another counter has saved.
     *
     * @phpstan-impure
     */
    public static function transactionIdTaken(PaymentProvider $provider, string $transactionId): bool
    {
        return self::query()->where('provider', $provider)->where('transaction_id', $transactionId)->exists();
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
