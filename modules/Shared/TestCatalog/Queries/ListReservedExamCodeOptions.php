<?php

namespace Modules\Shared\TestCatalog\Queries;

use Modules\Shared\TestCatalog\Data\ReservedExamCodeOptionsData;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Services\ExamCode;

/**
 * The reserved codes of a department no item has taken yet (`BC100`, `BC111`…), for the Add exam form's code
 * dropdown, narrowed to those containing `search` (case ignored).
 */
final class ListReservedExamCodeOptions
{
    public function __construct(private readonly ExamCode $examCode) {}

    /**
     * @return list<string>
     */
    public function get(ReservedExamCodeOptionsData $data): array
    {
        $codes = $this->examCode->freeReservedCodes(Department::query()->findOrFail($data->departmentId));
        $search = mb_strtoupper(trim($data->search ?? ''));

        if ($search === '') {
            return $codes;
        }

        return array_values(array_filter($codes, fn (string $code): bool => str_contains($code, $search)));
    }
}
