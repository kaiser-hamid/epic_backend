<?php

namespace Modules\Shared\Branch\Services;

use Modules\Shared\Branch\Contracts\BranchModules;
use Modules\Shared\Branch\Models\BranchModule;

/**
 * Bound per request (scoped): each branch's modules are read once per request, so a request checking several
 * permissions asks the database once. A change saved by an admin applies from the next request.
 */
final class DatabaseBranchModules implements BranchModules
{
    /** @var array<int, list<string>> branch id => enabled modules */
    private array $enabled = [];

    public function enabledIn(int $branchId): array
    {
        return $this->enabled[$branchId] ??= BranchModule::query()->where('branch_id', $branchId)->orderBy('module')->pluck('module')->all();
    }

    public function isEnabled(int $branchId, string $module): bool
    {
        return in_array($module, $this->enabledIn($branchId), true);
    }
}
