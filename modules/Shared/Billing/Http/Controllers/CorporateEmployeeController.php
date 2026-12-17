<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\Shared\Billing\Actions\CreateCorporateEmployee;
use Modules\Shared\Billing\Actions\DeleteCorporateEmployee;
use Modules\Shared\Billing\Actions\ImportCorporateEmployees;
use Modules\Shared\Billing\Actions\UpdateCorporateEmployee;
use Modules\Shared\Billing\Data\CorporateEmployeeData;
use Modules\Shared\Billing\Data\ImportCorporateEmployeesData;
use Modules\Shared\Billing\Http\Resources\CorporateEmployeeImportResource;
use Modules\Shared\Billing\Http\Resources\CorporateEmployeeResource;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Billing\Queries\CorporateEmployeeTemplate;
use Modules\Shared\Billing\Queries\ListCorporateEmployees;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A company's Employees (`/api/billing/corporate-checkups/{company}/employees`): the list, Add, Edit, Delete, the
 * sheet template and Import.
 */
final class CorporateEmployeeController
{
    public function __construct(
        private readonly ListCorporateEmployees $listEmployees,
        private readonly CreateCorporateEmployee $createEmployee,
        private readonly UpdateCorporateEmployee $updateEmployee,
        private readonly DeleteCorporateEmployee $deleteEmployee,
        private readonly ImportCorporateEmployees $importEmployees,
        private readonly CorporateEmployeeTemplate $template,
    ) {}

    public function index(Request $request, Corporate $checkupCompany): AnonymousResourceCollection
    {
        return CorporateEmployeeResource::collection($this->listEmployees->get($checkupCompany, $request));
    }

    public function store(Request $request, Corporate $checkupCompany, CorporateEmployeeData $data): CorporateEmployeeResource
    {
        return CorporateEmployeeResource::make($this->createEmployee->handle($request->user(), $checkupCompany, $data));
    }

    public function update(Request $request, Corporate $checkupCompany, CorporateEmployee $employee, CorporateEmployeeData $data): CorporateEmployeeResource
    {
        return CorporateEmployeeResource::make($this->updateEmployee->handle($request->user(), $employee, $data));
    }

    public function destroy(Corporate $checkupCompany, CorporateEmployee $employee): Response
    {
        $this->deleteEmployee->handle($employee);

        return response()->noContent();
    }

    public function import(Request $request, Corporate $checkupCompany, ImportCorporateEmployeesData $data): CorporateEmployeeImportResource
    {
        return CorporateEmployeeImportResource::make($this->importEmployees->handle($request->user(), $checkupCompany, $data));
    }

    public function template(Corporate $checkupCompany): BinaryFileResponse
    {
        return response()
            ->download($this->template->get($checkupCompany), Str::slug($checkupCompany->name).'-employees.xlsx')
            ->deleteFileAfterSend();
    }
}
