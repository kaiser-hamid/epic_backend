<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\DiscountApprovalEntry;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalType;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Rbac\Contracts\AccessChecker;
use Modules\Shared\Rbac\Enums\SharedPermission;

/**
 * The cash in-charge's Discount approvals: in the session branch, by `filter[status]` (`pending`, the default,
 * `approved` or `rejected`), newest first, `per_page` up to 100, one list of two kinds (`DiscountApprovalType`):
 *
 * - bills whose own discount needs an approval the user may decide (one permission per `DiscountApproval`), dated by
 *   when the bill was billed;
 * - Exam Adds whose new lines' discount needed approval, for staff holding `sh.billing.item.add.approve`, dated by
 *   when the exams were added. Pending ones on a bill cancelled since are left out: nothing is left to decide.
 */
final class ListDiscountApprovals
{
    private const int DEFAULT_PER_PAGE = 25;

    private const int MAX_PER_PAGE = 100;

    public function __construct(
        private readonly CurrentBranch $currentBranch,
        private readonly AccessChecker $accessChecker,
    ) {}

    /**
     * @return LengthAwarePaginator<int, DiscountApprovalEntry>
     *
     * @throws ValidationException
     */
    public function get(User $user, Request $request): LengthAwarePaginator
    {
        $status = $this->status($request);
        $perPage = min(max($request->integer('per_page', self::DEFAULT_PER_PAGE), 1), self::MAX_PER_PAGE);
        $parts = array_values(array_filter([$this->invoiceDiscounts($user, $status), $this->examAdds($user, $status)]));

        if ($parts === []) {
            return new Paginator([], 0, $perPage);
        }

        $union = array_shift($parts);

        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        $page = DB::query()->fromSub($union, 'approvals')
            ->orderByDesc('requested_at')
            ->orderBy('type')
            ->orderByDesc('record_id')
            ->paginate($perPage)
            ->withQueryString();

        return $page->setCollection(collect($this->entries($page->getCollection()->all())));
    }

    /**
     * The bills whose own discount the user may decide.
     */
    private function invoiceDiscounts(User $user, DiscountApprovalStatus $status): ?QueryBuilder
    {
        $approvals = array_values(array_filter(
            DiscountApproval::cases(),
            fn (DiscountApproval $approval): bool => $this->accessChecker->allows($user, $approval->permission()),
        ));

        if ($approvals === []) {
            return null;
        }

        return Billing::query()
            ->where('branch_id', $this->currentBranch->id())
            ->whereHas('discount', fn (Builder $query) => $query
                ->whereIn('approval', $approvals)
                ->where('approval_status', $status))
            ->selectRaw("'".DiscountApprovalType::InvoiceDiscount->value."' as type, id as record_id, billed_at as requested_at")
            ->toBase();
    }

    /**
     * The Exam Adds whose new lines' discount needed approval, for staff who may decide them.
     */
    private function examAdds(User $user, DiscountApprovalStatus $status): ?QueryBuilder
    {
        if (! $this->accessChecker->allows($user, SharedPermission::BillingItemAddApprove)) {
            return null;
        }

        return BillingChange::query()
            ->where('branch_id', $this->currentBranch->id())
            ->where('kind', InvoiceChangeKind::ItemsAdded)
            ->where('approval_status', $status)
            ->when($status === DiscountApprovalStatus::Pending, fn (Builder $query) => $query
                ->whereHas('billing', fn (Builder $billing) => $billing->where('status', BillingStatus::Active)))
            ->selectRaw("'".DiscountApprovalType::ExamAdd->value."' as type, id as record_id, created_at as requested_at")
            ->toBase();
    }

    /**
     * The page's rows with their records loaded, in list order.
     *
     * @param  list<object{type: string, record_id: int}>  $rows
     * @return list<DiscountApprovalEntry>
     */
    private function entries(array $rows): array
    {
        $ids = fn (DiscountApprovalType $type): array => array_map(
            fn (object $row): int => (int) $row->record_id,
            array_values(array_filter($rows, fn (object $row): bool => $row->type === $type->value)),
        );

        $billings = Billing::query()
            ->with(['patient', 'discount.decider', 'creator', 'items'])
            ->findMany($ids(DiscountApprovalType::InvoiceDiscount))
            ->keyBy('id');
        $changes = BillingChange::query()
            ->with([
                'billing.patient', 'billing.discount', 'billing.items', 'creator', 'decider',
                'addedItems.testItem' => fn ($query) => $query->withTrashed(),
            ])
            ->findMany($ids(DiscountApprovalType::ExamAdd))
            ->keyBy('id');

        return array_map(function (object $row) use ($billings, $changes): DiscountApprovalEntry {
            $type = DiscountApprovalType::from($row->type);

            return $type === DiscountApprovalType::InvoiceDiscount
                ? new DiscountApprovalEntry($type, billing: $billings[$row->record_id])
                : new DiscountApprovalEntry($type, change: $changes[$row->record_id]);
        }, $rows);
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
