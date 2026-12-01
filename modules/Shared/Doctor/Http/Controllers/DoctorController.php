<?php

namespace Modules\Shared\Doctor\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Doctor\Actions\CreateDoctor;
use Modules\Shared\Doctor\Data\CreateDoctorData;
use Modules\Shared\Doctor\Http\Resources\DoctorResource;
use Modules\Shared\Doctor\Queries\LookupDoctors;
use Modules\Shared\Support\Data\SearchLookupData;

final class DoctorController
{
    public function __construct(
        private readonly LookupDoctors $lookupDoctors,
        private readonly CreateDoctor $createDoctor,
    ) {}

    public function lookup(SearchLookupData $data): AnonymousResourceCollection
    {
        return DoctorResource::collection($this->lookupDoctors->get($data));
    }

    public function store(Request $request, CreateDoctorData $data): DoctorResource
    {
        return DoctorResource::make($this->createDoctor->handle($request->user(), $data));
    }
}
