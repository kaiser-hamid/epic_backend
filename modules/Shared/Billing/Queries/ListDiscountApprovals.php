<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Rbac\Contracts\AccessChecker;

/**
 * The cash in-charge's list: the session branch's bills whose discount needs an approval the user may decide (one
 * permission per `DiscountApproval`), by `filter[status]`: `pending` (default), `approved` or `rejected`. Newest
 * bill first; `per_page` up to 100.
 */
final class ListDiscountApprovals
{
    public function __construct(
        private readonly CurrentBranch $currentBranch,
        private readonly AccessChecker $accessChecker,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Billing>
     *
     * @throws ValidationException
     */
    public function get(User $user, Request $request): LengthAwarePaginator
    {
        $status = $this->status($request);
        $approvals = array_values(array_filter(
            DiscountApproval::cases(),
            fn (DiscountApproval $approval): bool => $this->accessChecker->allows($user, $approval->permission()),
        ));

        return Billing::query()
            ->where('branch_id', $this->currentBranch->id())
            ->whereHas('discount', fn (Builder $query) => $query
                ->whereIn('approval', $approvals)
                ->where('approval_status', $status))
            ->with(['patient', 'discount.decider', 'creator', 'items'])
            ->orderByDesc('billed_at')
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
