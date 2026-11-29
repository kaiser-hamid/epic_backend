<?php

namespace Modules\Shared\Billing\Data;

use Illuminate\Validation\Rule;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PatientTypeField;

/**
 * The validation rules of the fields a patient type adds to a bill: required when the type uses them, prohibited
 * otherwise, so the error lands on the field itself. That a discount reference code is on the type's list is
 * checked by `CreateInvoice`.
 */
final class PatientTypeFieldRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function for(mixed $patientType): array
    {
        $patientType = is_string($patientType) ? PatientType::tryFrom($patientType) : null;
        $rules = [];

        foreach (PatientTypeField::cases() as $field) {
            $isUsed = $patientType !== null && in_array($field, $patientType->fields(), true);

            $rules[$field->value] = [
                'nullable',
                Rule::requiredIf($isUsed),
                Rule::prohibitedIf($patientType !== null && ! $isUsed),
                ...self::valueRules($field),
            ];
        }

        return $rules;
    }

    /**
     * @return list<mixed>
     */
    private static function valueRules(PatientTypeField $field): array
    {
        return match ($field) {
            PatientTypeField::HnCardNo, PatientTypeField::CorporatePatientId => ['string', 'max:50'],
            PatientTypeField::DiscountReference => ['string', 'max:30'],
            PatientTypeField::DiscountEmployee => ['integer', Rule::exists('users', 'id')],
            PatientTypeField::DiscountDoctor => ['integer', Rule::exists('sh_doctors', 'id')->where('is_active', true)->withoutTrashed()],
        };
    }
}
