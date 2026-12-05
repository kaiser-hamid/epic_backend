<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\DiscountReferenceEntry;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SpecialDoctorWard;

/**
 * The records a discount can be given for, by `DiscountReferenceType`: active staff accounts with an employee id
 * (`users`, the employee id as the code, as for the marketing employee), active labs (`sh_labs`), active special
 * doctors and medical wards (`sh_special_doctor_wards`).
 */
final class DiscountReferenceDirectory
{
    private const int LIMIT = 20;

    /**
     * Records whose code or name contains the term (case ignored): an exact code first, then by name. At most 20.
     *
     * @return list<DiscountReferenceEntry>
     */
    public function search(DiscountReferenceType $type, string $term): array
    {
        $term = trim($term);
        $code = $this->codeColumn($type);

        return $this->active($type)
            ->where(fn (Builder $query) => $query
                ->whereLike($code, "%{$term}%")
                ->orWhereLike('name', "%{$term}%"))
            ->orderByRaw("upper({$code}) = ? desc", [mb_strtoupper($term)])
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (User|Lab|SpecialDoctorWard $record): DiscountReferenceEntry => $this->entry($type, $record))
            ->values()
            ->all();
    }

    /**
     * The active record with this id; null when there is none (or it is inactive).
     */
    public function find(DiscountReferenceType $type, int $id): ?DiscountReferenceEntry
    {
        $record = $this->active($type)->whereKey($id)->first();

        return $record === null ? null : $this->entry($type, $record);
    }

    /**
     * @return Builder<User>|Builder<Lab>|Builder<SpecialDoctorWard>
     */
    private function active(DiscountReferenceType $type): Builder
    {
        return match ($type) {
            DiscountReferenceType::Staff => User::query()->where('is_active', true)->whereNotNull('employee_id'),
            DiscountReferenceType::Lab => Lab::query()->where('is_active', true),
            DiscountReferenceType::SpecialDoctorWard => SpecialDoctorWard::query()->where('is_active', true),
        };
    }

    private function codeColumn(DiscountReferenceType $type): string
    {
        return $type === DiscountReferenceType::Staff ? 'employee_id' : 'code';
    }

    private function entry(DiscountReferenceType $type, User|Lab|SpecialDoctorWard $record): DiscountReferenceEntry
    {
        return new DiscountReferenceEntry(
            type: $type,
            id: $record->id,
            code: $record instanceof User ? (string) $record->employee_id : $record->code,
            name: $record->name,
        );
    }
}
