<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Modules\Shared\Billing\Actions\CreateDiscountReference;
use Modules\Shared\Billing\Actions\DeleteDiscountReference;
use Modules\Shared\Billing\Actions\UpdateDiscountReference;
use Modules\Shared\Billing\Data\DiscountReferenceData;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Http\Resources\DiscountReferenceRecordResource;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;
use Modules\Shared\Billing\Queries\ListDiscountReferences;

/**
 * Config > Marketing: the discount reference lists, one per `DiscountReferenceType` with a slug
 * (`/api/marketing/{list}`). The route binds the list from its slug and the entry from the list's table.
 */
final class DiscountReferenceListController
{
    public function __construct(
        private readonly ListDiscountReferences $listDiscountReferences,
        private readonly CreateDiscountReference $createDiscountReference,
        private readonly UpdateDiscountReference $updateDiscountReference,
        private readonly DeleteDiscountReference $deleteDiscountReference,
    ) {}

    public function index(Request $request, DiscountReferenceType $discountReferenceList): AnonymousResourceCollection
    {
        return DiscountReferenceRecordResource::collection($this->listDiscountReferences->get($discountReferenceList, $request));
    }

    public function show(
        DiscountReferenceType $discountReferenceList,
        Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard $discountReference,
    ): DiscountReferenceRecordResource {
        return DiscountReferenceRecordResource::make($discountReference);
    }

    public function store(DiscountReferenceType $discountReferenceList, DiscountReferenceData $data): DiscountReferenceRecordResource
    {
        return DiscountReferenceRecordResource::make($this->createDiscountReference->handle($discountReferenceList, $data));
    }

    public function update(
        DiscountReferenceType $discountReferenceList,
        Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard $discountReference,
        DiscountReferenceData $data,
    ): DiscountReferenceRecordResource {
        return DiscountReferenceRecordResource::make($this->updateDiscountReference->handle($discountReferenceList, $discountReference, $data));
    }

    public function destroy(
        DiscountReferenceType $discountReferenceList,
        Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard $discountReference,
    ): Response {
        $this->deleteDiscountReference->handle($discountReference);

        return response()->noContent();
    }
}
