<?php

namespace Modules\Shared\Doctor\Http\Controllers;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Doctor\Http\Resources\DoctorDepartmentResource;
use Modules\Shared\Doctor\Queries\ListDoctorDepartmentOptions;

final class DoctorDepartmentOptionController
{
    public function __construct(private readonly ListDoctorDepartmentOptions $listDoctorDepartmentOptions) {}

    public function __invoke(): AnonymousResourceCollection
    {
        return DoctorDepartmentResource::collection($this->listDoctorDepartmentOptions->get());
    }
}
