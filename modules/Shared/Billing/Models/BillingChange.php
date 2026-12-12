<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;

/**
 * One change made to a bill after it was saved, kept for its history and the billing reports. `details` holds the
 * values before and after (`{old: {...}, new: {...}}`, only what changed). Never updated or deleted.
 */
#[Table('sh_billing_changes')]
#[Fillable(['billing_id', 'branch_id', 'kind', 'reason', 'details', 'created_by'])]
final class BillingChange extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => InvoiceChangeKind::class,
            'details' => 'array',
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
