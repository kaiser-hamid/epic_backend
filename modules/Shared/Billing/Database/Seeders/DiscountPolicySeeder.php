<?php

namespace Modules\Shared\Billing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Queries\ListPatientTypes;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;

/**
 * The discount table.
 *
 * - Rates: `docs/discount/epic_discount_policy.csv` (rows 1–14, SL kept as the sort order), plus the General Patient
 *   policy (25 % on Pathology Regular, Pathology Special, Imaging and MRI & CT Scan; not in the CSV).
 * - Which discounts are offered, which need a listed code ("Need backend check") and which need the cash
 *   in-charge's approval ("Need approval"): `docs/discount/discount-policy-updates.csv` (2026-12-05). Since
 *   2026-12-06 the Corporate, Sister Concern, Vendor and Director & Shareholder policies also name an entry of their
 *   Config > Marketing list. Lab to Lab is
 *   30 % and Special Doctor & Medical Ward 40 % on every group; Requested Discount and Known Customer / VIP are typed
 *   on the bill (custom).
 * - Rows without rates (Dignitaries, Corporate Customers, Concern Doctors, Thesis, Hospital Staff) are inactive
 *   until their rates are set.
 *
 * Matched on `code`: re-running adds missing rows and leaves an edited row alone.
 */
final class DiscountPolicySeeder extends Seeder
{
    /**
     * Rates in percent, in the CSV's column order.
     *
     * @var list<DiscountGroup>
     */
    private const array COLUMNS = [
        DiscountGroup::PathologyRegular, DiscountGroup::PathologySpecial, DiscountGroup::Imaging, DiscountGroup::CtMri,
        DiscountGroup::Vaccination, DiscountGroup::Physiotherapy, DiscountGroup::Daycare, DiscountGroup::BloodBank,
        DiscountGroup::Outsourcing,
    ];

    private const array ALL_30 = [30, 30, 30, 30, 30, 30, 30, 30, 30];

    private const array ALL_40 = [40, 40, 40, 40, 40, 40, 40, 40, 40];

    /**
     * `percents`: in the column order; null = no rates (inactive unless custom).
     *
     * @var list<array{0: int, 1: string, 2: string, 3: PatientType, 4: list<int>|null, 5?: array{custom?: bool, reference?: DiscountReferenceType, approval?: DiscountApproval, active?: bool}}>
     */
    private const array POLICIES = [
        [0, 'GENERAL', 'General Patient', PatientType::General, [25, 25, 25, 25, 0, 0, 0, 0, 0]],
        [1, 'DIRECTOR_FAMILY', 'Director & Family', PatientType::Director, [100, 100, 100, 100, 100, 100, 100, 100, 100],
            ['reference' => DiscountReferenceType::DirectorShareholder]],
        [2, 'SHAREHOLDER_FAMILY', 'Shareholder & Family', PatientType::Director, [70, 70, 35, 35, 0, 0, 0, 0, 0],
            ['reference' => DiscountReferenceType::DirectorShareholder]],
        [3, 'DIRECTOR_SHAREHOLDER_RELATIVE', 'Relative of Director and Shareholder', PatientType::Director, [40, 25, 25, 25, 0, 0, 0, 0, 0],
            ['reference' => DiscountReferenceType::DirectorShareholder]],
        [4, 'INHOUSE_PHYSICIAN_FAMILY', 'In House Physician & Family', PatientType::Doctor, [60, 35, 35, 35, 100, 30, 20, 20, 30]],
        [5, 'OUTDOOR_PHYSICIAN', 'Outdoor Physician, Reporting Consultant & Intern Doctor with Family and CMCH Students', PatientType::Doctor, [50, 30, 30, 30, 50, 20, 15, 15, 30]],
        [6, 'MEDICAL_STUDENT_STAFF', 'Medical Students & Medical Staff with Family', PatientType::Doctor, [40, 25, 30, 30, 50, 15, 15, 15, 25]],
        [7, 'EMPLOYEE_FAMILY', 'EHCL Employee & Family', PatientType::Staff, [65, 35, 35, 35, 50, 30, 25, 20, 30],
            ['reference' => DiscountReferenceType::Staff, 'approval' => DiscountApproval::Staff]],
        [8, 'EMPLOYEE_CLOSE_RELATIVE', 'EHCL Employee Close Relatives', PatientType::Staff, [40, 25, 30, 30, 50, 15, 20, 15, 25],
            ['reference' => DiscountReferenceType::Staff, 'approval' => DiscountApproval::Staff]],
        [9, 'EMPLOYEE_RELATIVE', 'EHCL Employee Relatives', PatientType::Staff, [30, 25, 25, 25, 50, 15, 10, 10, 25],
            ['reference' => DiscountReferenceType::Staff, 'approval' => DiscountApproval::Staff]],
        [10, 'SISTER_CONCERN_FAMILY', 'EHCL Sister Concern Members & Family', PatientType::SisterConcern, [55, 30, 30, 30, 50, 15, 15, 15, 25],
            ['reference' => DiscountReferenceType::SisterConcern, 'approval' => DiscountApproval::SisterConcern]],
        [11, 'VENDOR_FAMILY', 'EHCL Vendors with Family', PatientType::Vendor, [40, 30, 30, 30, 50, 15, 10, 10, 25],
            ['reference' => DiscountReferenceType::Vendor, 'approval' => DiscountApproval::Vendor]],
        [12, 'DIGNITARY', 'Person under Special Considerations (Dignitaries)', PatientType::HnCard, null],
        [13, 'CORPORATE', 'Corporate Customers', PatientType::Corporate, null,
            ['reference' => DiscountReferenceType::Corporate]],
        [14, 'CONCERN_DOCTOR_SPECIAL', 'Special Rate for Concern Doctors (Thesis/Study & Research)', PatientType::Doctor, null],
        [15, 'REQUESTED', 'Requested Discount', PatientType::General, null,
            ['custom' => true, 'approval' => DiscountApproval::Requested]],
        [16, 'THESIS', 'Thesis Policy', PatientType::General, null, []],
        [17, 'LAB_TO_LAB', 'Lab to Lab', PatientType::LabToLab, self::ALL_30, ['reference' => DiscountReferenceType::Lab]],
        [18, 'SPECIAL_DOCTOR_WARD', 'Special Doctor & Medical Ward', PatientType::SpecialDoctor, self::ALL_40,
            ['reference' => DiscountReferenceType::SpecialDoctorWard]],
        [19, 'KNOWN_CUSTOMER', 'Known Customer / VIP / Political Figure', PatientType::KnownCustomer, null,
            ['custom' => true, 'approval' => DiscountApproval::KnownCustomer]],
        [20, 'HOSPITAL_STAFF', 'Hospital Staff', PatientType::HospitalStaff, null],
    ];

    public function __construct(private readonly ListPatientTypes $patientTypes) {}

    public function run(): void
    {
        foreach (self::POLICIES as $policy) {
            [$sortOrder, $code, $name, $patientType, $percents] = $policy;
            $options = $policy[5] ?? [];
            $isCustom = $options['custom'] ?? false;
            $rates = [];

            foreach (self::COLUMNS as $index => $group) {
                $percent = $percents[$index] ?? 0;
                $rates[$group->rateColumn()] = $percent === 0 ? null : $percent * 100;
            }

            DiscountPolicy::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'patient_type' => $patientType,
                'sort_order' => $sortOrder,
                ...$rates,
                'is_custom' => $isCustom,
                'reference_type' => $options['reference'] ?? null,
                'approval' => $options['approval'] ?? null,
                'is_active' => $isCustom || $percents !== null,
            ]);
        }

        $this->patientTypes->forget();
    }
}
