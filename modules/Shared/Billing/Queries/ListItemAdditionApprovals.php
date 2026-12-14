<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Branch\Contracts\CurrentBranch;

/**
 * Exam Add approvals: the session branch's Exam Adds whose new lines' discount needed approval, by `filter[status]`
 * (`pending`, the default, `approved` or `rejected`), newest first. Pending ones on a bill cancelled since are left
 * out: nothing is left to decide.
 */
final class ListItemAdditionApprovals
{
    public function __construct(private readonly CurrentBranch $currentBranch) {}

    /**
     * @return LengthAwarePaginator<int, BillingChange>
     *
     * @throws ValidationException
     */
    public function get(Request $request): LengthAwarePaginator
    {
        $status = $this->status($request);

        return BillingChange::query()
            ->where('branch_id', $this->currentBranch->id())
            ->where('kind', InvoiceChangeKind::ItemsAdded)
            ->where('approval_status', $status)
            ->when($status === DiscountApprovalStatus::Pending, fn (Builder $query) => $query
                ->whereHas('billing', fn (Builder $billing) => $billing->where('status', BillingStatus::Active)))
            ->with(['billing.patient', 'billing.discount', 'billing.items', 'addedItems.testItem' => fn ($query) => $query->withTrashed(), 'creator', 'decider'])
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }

    /**
     * @throws ValidationException
     */
    private function status(Request $request): DiscountApprovalStatus
    {
        $value = $request->input('filter.status', DiscountApprovalStatus::Pending->value);
        $allowed = [DiscountApprovalStatus::Pending->value, DiscountApprovalStatus::Approved->value, DiscountApprovalStatus::Rejected->value];

        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw ValidationException::withMessages(['filter.status' => 'The status must be one of: '.implode(', ', $allowed).'.']);
        }

        return DiscountApprovalStatus::from($value);
    }
}
