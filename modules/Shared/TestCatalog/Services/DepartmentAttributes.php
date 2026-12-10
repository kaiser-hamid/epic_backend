<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\DepartmentData;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Checks a department form, then fills the department (new or existing) with it:
 *
 * - `code` and `numbering_code` are unique (deleted departments included, case ignored) and never change once
 *   created. The numbering code is kept in capitals; it starts the department's test item codes. It may not be one of
 *   the prefixes of items coded without a department (`ExamCode::itemPrefixes()`: `DC` for urgent delivery items).
 * - `test_type` and `kind` decide the bill copy and whether a bill opens a module's record, so they are fixed once
 *   any test item (deleted ones included) is under the department.
 */
final class DepartmentAttributes
{
    /**
     * @throws ValidationException
     */
    public function fill(Department $department, DepartmentData $data): void
    {
        $errors = $department->exists ? $this->updateErrors($department, $data) : $this->createErrors($data);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $department->fill([
            'code' => $data->code,
            'numbering_code' => mb_strtoupper($data->numberingCode),
            'name' => $data->name,
            'test_type' => $data->testType,
            'kind' => $data->kind,
            'is_active' => $data->isActive,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function createErrors(DepartmentData $data): array
    {
        $codeTaken = Department::withTrashed()->whereRaw('upper(code) = ?', [mb_strtoupper($data->code)])->exists();
        $numberingCode = mb_strtoupper($data->numberingCode);
        $numberingCodeTaken = Department::withTrashed()->where('numbering_code', $numberingCode)->exists();

        return array_filter([
            'code' => $codeTaken ? 'This code is already taken.' : null,
            'numbering_code' => match (true) {
                in_array($numberingCode, ExamCode::itemPrefixes(), true) => 'This numbering code is kept for urgent delivery items or consumables.',
                $numberingCodeTaken => 'This numbering code is already taken.',
                default => null,
            },
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function updateErrors(Department $department, DepartmentData $data): array
    {
        $errors = [];

        if ($data->code !== $department->code) {
            $errors['code'] = 'The code cannot change.';
        }

        if (mb_strtoupper($data->numberingCode) !== $department->numbering_code) {
            $errors['numbering_code'] = 'The numbering code cannot change.';
        }

        $settingChanged = $data->testType !== $department->test_type || $data->kind !== $department->kind;

        if ($settingChanged && TestItem::withTrashed()->where('department_id', $department->id)->exists()) {
            if ($data->testType !== $department->test_type) {
                $errors['test_type'] = 'The department has test items, so its test type cannot change.';
            }

            if ($data->kind !== $department->kind) {
                $errors['kind'] = 'The department has test items, so its kind cannot change.';
            }
        }

        return $errors;
    }
}
