<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\TestCatalog\Actions\CreateDepartment;
use Modules\Shared\TestCatalog\Actions\UpdateDepartment;
use Modules\Shared\TestCatalog\Data\DepartmentData;
use Modules\Shared\TestCatalog\Http\Resources\DepartmentResource;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Queries\ListDepartments;

/**
 * Diagnostic System > Configuration > Departments (`/api/catalog/departments`).
 */
final class DepartmentController
{
    public function __construct(
        private readonly ListDepartments $listDepartments,
        private readonly CreateDepartment $createDepartment,
        private readonly UpdateDepartment $updateDepartment,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return DepartmentResource::collection($this->listDepartments->get($request));
    }

    public function store(DepartmentData $data): DepartmentResource
    {
        return DepartmentResource::make($this->createDepartment->handle($data));
    }

    public function update(Department $department, DepartmentData $data): DepartmentResource
    {
        return DepartmentResource::make($this->updateDepartment->handle($department, $data));
    }
}
