<?php

namespace Modules\Shared\TestCatalog\Queries;

use Modules\Shared\TestCatalog\Data\ConsumableReservedCodeOptionsData;
use Modules\Shared\TestCatalog\Data\ReservedExamCodeOptionsData;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Services\ExamCode;

/**
 * The reserved codes no item has taken yet, for the code dropdown of the Add exam form (a department's, `BC100`…)
 * and of the Add consumable form (a needle role's, `NDL100`…; containers have none, their codes are generated), narrowed to those containing `search` (case ignored).
 */
final class ListReservedExamCodeOptions
{
    public function __construct(private readonly ExamCode $examCode) {}

    /**
     * @return list<string>
     */
    public function get(ReservedExamCodeOptionsData $data): array
    {
        $department = Department::query()->findOrFail($data->departmentId);

        return $this->matching($this->examCode->freeReservedCodes($department->numbering_code), $data->search);
    }

    /**
     * @return list<string>
     */
    public function forConsumable(ConsumableReservedCodeOptionsData $data): array
    {
        if ($data->consumableRole->hasMasterCode()) {
            return [];
        }

        return $this->matching($this->examCode->freeReservedCodes($data->consumableRole->codePrefix()), $data->search);
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function matching(array $codes, ?string $search): array
    {
        $search = mb_strtoupper(trim($search ?? ''));

        if ($search === '') {
            return $codes;
        }

        return array_values(array_filter($codes, fn (string $code): bool => str_contains($code, $search)));
    }
}
