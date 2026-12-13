<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;

/**
 * One change made to a bill after it was saved, kept for its history and the billing reports. `details` holds the
 * values before and after (`{old: {...}, new: {...}}`, only what changed). Never updated or deleted, except that an Exam
 * Add on a bill whose discount needs approval records the in-charge's decision on its new lines' discount
 * (`approval_status`, `approved_discount_amount`, who decided, when and the remark).
 */
#[Table('sh_billing_changes')]
#[Fillable([
    'billing_id', 'branch_id', 'kind', 'reason', 'details', 'created_by', 'approval_status', 'requested_discount_amount',
    'approved_discount_amount', 'decided_by', 'decided_at', 'decision_remark',
])]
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
            'approval_status' => DiscountApprovalStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /**
     * An Exam Add whose new lines' discount waits for the cash in-charge.
     */
    public function isPending(): bool
    {
        return $this->approval_status === DiscountApprovalStatus::Pending;
    }

    /**
     * The lines an Exam Add put on the bill.
     *
     * @return HasMany<BillingItem, $this>
     */
    public function addedItems(): HasMany
    {
        return $this->hasMany(BillingItem::class, 'added_in_change_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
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
