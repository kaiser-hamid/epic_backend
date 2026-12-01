<?php

namespace Modules\Shared\Branch\Services;

use Illuminate\Http\Request;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Branch\Models\Branch;

/**
 * Bound per request (scoped): the session's branch is loaded once per request, however many middleware,
 * Actions and Policies ask for it.
 */
final class SessionCurrentBranch implements CurrentBranch
{
    public const SESSION_KEY = 'branch_id';

    private ?Branch $branch = null;

    public function __construct(private readonly Request $request) {}

    public function id(): ?int
    {
        if (! $this->request->hasSession()) {
            return null;
        }

        $branchId = $this->request->session()->get(self::SESSION_KEY);

        return $branchId === null ? null : (int) $branchId;
    }

    public function get(): ?Branch
    {
        $branchId = $this->id();

        if ($branchId === null) {
            return null;
        }

        if ($this->branch?->getKey() !== $branchId) {
            $this->branch = Branch::query()->find($branchId);
        }

        return $this->branch;
    }
}
