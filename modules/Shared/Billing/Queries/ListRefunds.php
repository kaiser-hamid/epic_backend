<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Rbac\Contracts\AccessChecker;
use Modules\Shared\Rbac\Enums\SharedPermission;

/**
 * The Refunded list: the session branch's bills by `filter[status]`: `due` (default), the bills that owe the patient
 * money back (a cancelled bill with money paid on it, or one paid past its payable; `sh.billing.refund.due.view`), or
 * `refunded`, the bills with a refund paid (`sh.billing.refund.done.view`). Without a filter, the first tab the user
 * may see; a tab they may not see is refused (403). Latest cancel first; `per_page` up to 100. Rows carry their payments (for `refunded_amount`).
 */
final class ListRefunds
{
    public const string DUE = 'due';

    public const string REFUNDED = 'refunded';

    /** The permission each tab needs. */
    private const array PERMISSIONS = [
        self::DUE => SharedPermission::BillingRefundDueView,
        self::REFUNDED => SharedPermission::BillingRefundDoneView,
    ];

    public function __construct(
        private readonly CurrentBranch $currentBranch,
        private readonly AccessChecker $accessChecker,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Billing>
     *
     * @throws ValidationException
     * @throws AuthorizationException when the user may not see the tab asked for
     */
    public function get(User $user, Request $request): LengthAwarePaginator
    {
        $status = $this->status($user, $request);

        if (! $this->accessChecker->allows($user, self::PERMISSIONS[$status])) {
            throw new AuthorizationException;
        }

        $query = Billing::query()->where('branch_id', $this->currentBranch->id());

        if ($status === self::DUE) {
            $query->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('status', BillingStatus::Cancelled)->where('paid_amount', '>', 0))
                ->orWhereColumn('paid_amount', '>', 'amount'));
        } else {
            $query->whereHas('payments', fn (Builder $query) => $query->where('kind', BillingPaymentKind::Refund));
        }

        return $query
            ->with([
                'patient',
                'creator',
                'canceller',
                'payments' => fn (HasMany $query) => $query->oldest('id'),
                'payments.receiver',
            ])
            ->orderByRaw('cancelled_at desc nulls last')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }

    /**
     * @throws ValidationException
     */
    private function status(User $user, Request $request): string
    {
        $default = $this->accessChecker->allows($user, self::PERMISSIONS[self::DUE]) ? self::DUE : self::REFUNDED;
        $value = $request->input('filter.status', $default);
        $allowed = [self::DUE, self::REFUNDED];

        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw ValidationException::withMessages(['filter.status' => 'The status must be one of: '.implode(', ', $allowed).'.']);
        }

        return $value;
    }
}
