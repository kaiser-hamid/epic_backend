<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\DiscountReferenceType;

/**
 * The discount policy a bill applied (one per bill), snapshotted (`name`, `rates`: discount group → basis points)
 * so later policy changes never alter the bill. `amount` is the policy's part of the bill's discount now in force,
 * in paisa (the rounding cut-off is not part of it).
 *
 * A custom policy keeps `custom_rate_bp` when the cashier typed a %. A policy with a reference keeps its
 * `reference_type` and the record's `reference_code` and `reference_name` (the bill links the record itself). A policy needing approval keeps `approval`, `approval_status`, the
 * `requested_amount` the cashier saved, and once decided the `approved_amount` (0 when rejected), who decided,
 * when, and their remark.
 */
#[Table('sh_billing_discounts')]
#[Fillable([
    'billing_id', 'discount_policy_id', 'name', 'rates', 'custom_rate_bp', 'amount', 'reference_type', 'reference_code',
    'reference_name', 'approval', 'approval_status', 'requested_amount', 'approved_amount', 'decided_by', 'decided_at',
    'decision_remark',
])]
final class BillingDiscount extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rates' => 'array',
            'reference_type' => DiscountReferenceType::class,
            'approval' => DiscountApproval::class,
            'approval_status' => DiscountApprovalStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->approval_status === DiscountApprovalStatus::Pending;
    }

    /**
     * @return BelongsTo<Billing, $this>
     */
    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class, 'billing_id');
    }

    /**
     * @return BelongsTo<DiscountPolicy, $this>
     */
    public function discountPolicy(): BelongsTo
    {
        return $this->belongsTo(DiscountPolicy::class, 'discount_policy_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
