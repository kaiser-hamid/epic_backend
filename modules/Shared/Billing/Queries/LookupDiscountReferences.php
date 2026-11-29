<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Contracts\DiscountReferenceDirectory;
use Modules\Shared\Billing\Data\DiscountReference;
use Modules\Shared\Billing\Data\LookupDiscountReferencesData;

/**
 * The patient type's discount references whose code or name contains the search, for the bill form's picker.
 */
final class LookupDiscountReferences
{
    public function __construct(private readonly DiscountReferenceDirectory $directory) {}

    /**
     * @return list<DiscountReference>
     */
    public function get(LookupDiscountReferencesData $data): array
    {
        return $this->directory->search($data->patientType, $data->search);
    }
}
