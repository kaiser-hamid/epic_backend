<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\DiscountReferenceData;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;

/**
 * The columns of a Config > Marketing list entry, checked against its list: the code in upper case and unique within
 * the list (deleted entries keep theirs), and `kind` one of the list's kinds or absent when it has none.
 */
final class DiscountReferenceAttributes
{
    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function columns(
        DiscountReferenceType $list,
        DiscountReferenceData $data,
        Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard|null $record = null,
    ): array {
        $code = mb_strtoupper($data->code);

        $taken = $list->listModelClass()::query()
            ->withTrashed()
            ->where('code', $code)
            ->when($record !== null, fn ($query) => $query->whereKeyNot($record->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['code' => "{$list->label()} already have an entry with this code."]);
        }

        $columns = [
            'code' => $code,
            'name' => $data->name,
            'address' => $data->address,
            'phone' => $data->phone,
            'is_active' => $data->isActive,
        ];

        $kindEnum = $list->kindEnum();

        if ($kindEnum === null) {
            if ($data->kind !== null) {
                throw ValidationException::withMessages(['kind' => "{$list->label()} have no kind."]);
            }

            return $columns;
        }

        $kind = $data->kind === null ? null : $kindEnum::tryFrom($data->kind);

        if ($kind === null) {
            $allowed = implode(', ', array_map(fn ($case): string => $case->value, $kindEnum::cases()));

            throw ValidationException::withMessages(['kind' => "The kind must be one of: {$allowed}."]);
        }

        return ['kind' => $kind, ...$columns];
    }
}
