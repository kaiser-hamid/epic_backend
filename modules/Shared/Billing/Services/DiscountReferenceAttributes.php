<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\DiscountReferenceData;
use Modules\Shared\Billing\Enums\DiscountReferenceType;

/**
 * The editable columns of a Config > Marketing list entry (everything but the generated code), checked against its
 * list: `kind` one of the list's kinds, or absent when the list has none.
 */
final class DiscountReferenceAttributes
{
    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function columns(DiscountReferenceType $list, DiscountReferenceData $data): array
    {
        $columns = [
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
