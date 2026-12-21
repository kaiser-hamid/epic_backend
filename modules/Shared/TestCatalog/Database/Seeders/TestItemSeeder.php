<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\ReportType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemServiceItem;
use Modules\Shared\TestCatalog\Services\ExamCode;
use RuntimeException;

/**
 * 485 demo Lab and Imaging test items with realistic names and rates, coded per department by `ExamCode` (`HM001`,
 * `XR012`, skipping the reserved numbers), about 1 in 30 inactive, each discounted under its department's group
 * (Pathology Regular unless listed) and delivered in its department's demo hours, with a demo sample type, report
 * group and service items per department (and per exam for the exceptions): its tube, and the adult and child needles
 * when it is drawn with one. Histopathology and cytology exams list no tube: the patient brings the sample. The OGTT
 * is a group of exams collected as fasting blood sugar and urine sugar, at sequences 1 and 2 (2 hours after glucose),
 * each in its own tube; Blood Sugar 2 Hours ABF is drawn at sequence 2. Blood Bank items are the real price list in
 * `BloodBankTestItemSeeder`. Needs `DepartmentSeeder`, `ReservedExamNumberSeeder`,
 * `CollectionItemSeeder` and `ExamSetupMasterSeeder`. Skipped when Haematology already has items (fixed items added by
 * migrations, such as `BB-ADDL-DONOR`, do not count).
 */
final class TestItemSeeder extends Seeder
{
    private const COUNT = 485;

    /**
     * Demo guesses until the real catalog sets each item's group.
     *
     * @var array<string, DiscountGroup> department code => discount group
     */
    private const array DISCOUNT_GROUPS = [
        'MOLB' => DiscountGroup::PathologySpecial,
        'HIST' => DiscountGroup::PathologySpecial,
        'CYTO' => DiscountGroup::PathologySpecial,
        'FNAC' => DiscountGroup::PathologySpecial,
        'XRAY' => DiscountGroup::Imaging,
        'USG' => DiscountGroup::Imaging,
        'ECG' => DiscountGroup::Imaging,
        'ECHO' => DiscountGroup::Imaging,
        'ENDO' => DiscountGroup::Imaging,
        'EEG' => DiscountGroup::Imaging,
        'PFT' => DiscountGroup::Imaging,
        'CT' => DiscountGroup::CtMri,
        'MRI' => DiscountGroup::CtMri,
    ];

    /**
     * Demo turnaround until the real catalog sets each exam's own.
     *
     * @var array<string, array{0: int, 1: int}> department code => [normal hours, urgent hours]
     */
    private const array DELIVERY_HOURS = [
        'HAEM' => [6, 2],
        'BIOC' => [8, 3],
        'MICR' => [72, 48],
        'IMMU' => [24, 8],
        'SERO' => [8, 3],
        'HIST' => [120, 72],
        'FNAC' => [72, 48],
        'CYTO' => [72, 48],
        'CLIN' => [4, 2],
        'HORM' => [24, 6],
        'MOLB' => [48, 24],
        'XRAY' => [3, 1],
        'USG' => [2, 1],
        'CT' => [6, 2],
        'MRI' => [24, 6],
        'ECG' => [1, 1],
        'ECHO' => [2, 1],
        'ENDO' => [4, 2],
        'EEG' => [24, 6],
        'PFT' => [2, 1],
    ];

    /**
     * Demo collection per department until the real catalog sets each exam's own: [tube name, drawn with a needle,
     * own needle]. Departments not listed (imaging, histopathology, cytology) take no tube and no needle.
     *
     * @var array<string, array{0: string, 1: bool, 2: bool}>
     */
    private const array DEPARTMENT_COLLECTION = [
        'HAEM' => [CollectionItemSeeder::EDTA_TUBE, true, false],
        'BIOC' => [CollectionItemSeeder::RED_TUBE, true, false],
        'HORM' => [CollectionItemSeeder::RED_TUBE, true, false],
        'IMMU' => [CollectionItemSeeder::RED_TUBE, true, false],
        'SERO' => [CollectionItemSeeder::RED_TUBE, true, false],
        'MOLB' => [CollectionItemSeeder::EDTA_TUBE, true, true],
        'CLIN' => [CollectionItemSeeder::STERILE_CONTAINER, false, false],
        'MICR' => [CollectionItemSeeder::STERILE_CONTAINER, false, false],
    ];

    /**
     * Demo exams collected unlike their department: [tube name, drawn with a needle, own needle, own tube].
     *
     * @var array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
     */
    private const array EXAM_COLLECTION = [
        'Prothrombin Time (PT)' => [CollectionItemSeeder::CITRATE_TUBE, true, false, false],
        'APTT' => [CollectionItemSeeder::CITRATE_TUBE, true, false, false],
        'INR' => [CollectionItemSeeder::CITRATE_TUBE, true, false, false],
        'D-Dimer' => [CollectionItemSeeder::CITRATE_TUBE, true, false, false],
        'Fibrinogen' => [CollectionItemSeeder::CITRATE_TUBE, true, false, false],
        'Fasting Blood Sugar' => [CollectionItemSeeder::FLUORIDE_TUBE, true, false, false],
        'Random Blood Sugar' => [CollectionItemSeeder::FLUORIDE_TUBE, true, false, false],
        'Blood Sugar 2 Hours ABF' => [CollectionItemSeeder::FLUORIDE_TUBE, true, false, false],
        'Oral Glucose Tolerance Test (OGTT)' => [CollectionItemSeeder::FLUORIDE_TUBE, true, false, true],
        'HbA1c' => [CollectionItemSeeder::EDTA_TUBE, true, false, false],
        'Urine Sugar' => [CollectionItemSeeder::URINE_CONTAINER, false, false, false],
        'Arterial Blood Gas (ABG)' => [CollectionItemSeeder::HEPARIN_TUBE, true, true, true],
        'Blood Culture (Automated)' => [CollectionItemSeeder::STERILE_CONTAINER, true, true, true],
        'Culture & Sensitivity of Blood' => [CollectionItemSeeder::STERILE_CONTAINER, true, true, true],
    ];

    /**
     * What the phlebotomist is shown for some demo exams: [minimum collection volume, sample collection instructions].
     *
     * @var array<string, array{0: string|null, 1: string|null}>
     */
    private const array EXAM_NOTES = [
        'Fasting Blood Sugar' => ['2 ml', 'Patient fasting 8 to 10 hours.'],
        'Blood Sugar 2 Hours ABF' => ['2 ml', 'Draw 2 hours after breakfast.'],
        'Oral Glucose Tolerance Test (OGTT)' => [null, 'Fasting sample first, then give 75 gm glucose; draw again after 2 hours.'],
        'Lipid Profile' => ['3 ml', 'Patient fasting 10 to 12 hours.'],
        'Histopathology (Small Biopsy)' => [null, 'Specimen comes in 10% formalin; stick the LAB No label on its container.'],
    ];

    /**
     * Demo exams drawn after the first draw: exam name => sequence (legacy SCN).
     *
     * @var array<string, int>
     */
    private const array EXAM_SEQUENCES = [
        'Blood Sugar 2 Hours ABF' => 2,
    ];

    /**
     * Demo sample type of the departments that collect blood; other exams take theirs from their name.
     *
     * @var list<string> department codes
     */
    private const array BLOOD_DEPARTMENTS = ['HAEM', 'BIOC', 'HORM', 'IMMU', 'SERO', 'MOLB'];

    /**
     * Words in an exam's name that give its sample type, checked in order.
     *
     * @var array<string, string> word => sample type name
     */
    private const array SAMPLE_WORDS = [
        'Urine' => ExamSetupMasterSeeder::URINE,
        'Stool' => ExamSetupMasterSeeder::STOOL,
        'Sputum' => ExamSetupMasterSeeder::SPUTUM,
        'CSF' => ExamSetupMasterSeeder::CSF,
        'Swab' => ExamSetupMasterSeeder::SWAB,
        'Semen' => ExamSetupMasterSeeder::SEMEN,
        'Fluid' => ExamSetupMasterSeeder::BODY_FLUID,
        'Blood' => ExamSetupMasterSeeder::BLOOD,
    ];

    /**
     * The OGTT's sample collections: [exam name, sequence (1 = fasting, 2 = 2 hours after glucose)], each in its own
     * tube.
     *
     * @var list<array{0: string, 1: int}>
     */
    private const array OGTT_COLLECTIONS = [
        ['Fasting Blood Sugar', 1],
        ['Urine Sugar', 1],
        ['Fasting Blood Sugar', 2],
        ['Urine Sugar', 2],
    ];

    public function run(ExamCode $examCode): void
    {
        if (TestItem::query()->whereRelation('department', 'code', 'HAEM')->exists()) {
            return;
        }

        $departments = Department::query()->get()->keyBy('code');
        $masters = [
            'tubes' => TestItem::query()
                ->where('kind', TestItemKind::Consumable)
                ->where('consumable_type', ConsumableType::Tube)
                ->pluck('id', 'name')
                ->all(),
            'needles' => TestItem::query()
                ->where('kind', TestItemKind::Consumable)
                ->where('consumable_type', ConsumableType::Needle)
                ->where('is_active', true)
                ->orderBy('is_child')
                ->pluck('id')
                ->all(),
            'sampleTypes' => SampleType::query()->pluck('id', 'name')->all(),
            'reportGroups' => ReportGroup::query()->pluck('id', 'name')->all(),
        ];
        $items = [];
        $serviceItems = [];

        foreach ($this->catalog() as $departmentCode => $tests) {
            $department = $departments->get($departmentCode)
                ?? throw new RuntimeException("Department {$departmentCode} is missing; run DepartmentSeeder first.");
            foreach ($tests as $name => $rateInTaka) {
                if (count($items) === self::COUNT) {
                    break 2;
                }

                $code = $examCode->next($department);
                [$collection, $serviceItems[$code]] = $this->collection($departmentCode, $name, $masters);
                $items[] = [
                    'department_id' => $department->id,
                    'department_name' => $department->name,
                    'code' => $code,
                    'discount_group' => self::DISCOUNT_GROUPS[$departmentCode] ?? DiscountGroup::PathologyRegular,
                    'normal_delivery_hours' => self::DELIVERY_HOURS[$departmentCode][0] ?? null,
                    'urgent_delivery_hours' => self::DELIVERY_HOURS[$departmentCode][1] ?? null,
                    'name' => $name,
                    'rate' => $rateInTaka * 100,
                    ...$collection,
                    ...$this->report($departmentCode, $masters['reportGroups']),
                ];
            }
        }

        if (count($items) < self::COUNT) {
            throw new RuntimeException('The test catalog has fewer than '.self::COUNT.' items.');
        }

        TestItem::factory()
            ->count(self::COUNT)
            ->state(new Sequence(fn (Sequence $sequence): array => [
                ...$items[$sequence->index],
                'is_active' => fake()->boolean(97),
            ]))
            ->create();

        $this->serviceItems($serviceItems);
        $this->ogttPanel();
        $this->laterDraws();
    }

    /**
     * Lists each exam's demo tube and needles as its service items.
     *
     * @param  array<string, list<int>>  $serviceItems  exam code => item ids, in order
     */
    private function serviceItems(array $serviceItems): void
    {
        $exams = TestItem::query()->whereIn('code', array_keys($serviceItems))->pluck('id', 'code');
        $now = now();
        $rows = [];

        foreach ($serviceItems as $code => $itemIds) {
            foreach ($itemIds as $index => $itemId) {
                $rows[] = [
                    'test_item_id' => $exams[$code],
                    'service_item_id' => $itemId,
                    'is_active' => true,
                    'position' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            TestItemServiceItem::query()->insert($chunk);
        }
    }

    /**
     * Makes the OGTT a group of its sample collections, all of them active, drawn at 2 collection times.
     */
    private function ogttPanel(): void
    {
        $names = ['Oral Glucose Tolerance Test (OGTT)', ...array_column(self::OGTT_COLLECTIONS, 0)];
        $exams = TestItem::query()->whereIn('name', $names)->get()->keyBy('name');
        $ogtt = $exams->get($names[0]) ?? throw new RuntimeException('The OGTT is missing from the demo catalog.');

        foreach (self::OGTT_COLLECTIONS as $index => [$name, $sequence]) {
            $part = $exams->get($name) ?? throw new RuntimeException("{$name} is missing from the demo catalog.");
            $ogtt->collections()->create([
                'part_item_id' => $part->id,
                'sequence' => $sequence,
                'own_tube' => true,
                'position' => $index + 1,
            ]);
        }

        $ogtt->update(['collection_times' => max(array_column(self::OGTT_COLLECTIONS, 1))]);
        TestItem::query()->whereKey($exams->modelKeys())->update(['is_active' => true]);
    }

    /**
     * The exams drawn after the first draw list themselves at their sequence.
     */
    private function laterDraws(): void
    {
        foreach (self::EXAM_SEQUENCES as $name => $sequence) {
            $exam = TestItem::query()->where('name', $name)->first()
                ?? throw new RuntimeException("{$name} is missing from the demo catalog.");
            $exam->update(['collection_times' => $sequence]);
            $exam->collections()->create(['part_item_id' => $exam->id, 'sequence' => $sequence, 'position' => 1]);
        }
    }

    /**
     * The exam's demo collection columns, and its service items: its tube, then the adult and child needles when it
     * is drawn with one.
     *
     * @param  array{tubes: array<string, int>, needles: list<int>, sampleTypes: array<string, int>, reportGroups: array<string, int>}  $masters  name => id each; needles adult first
     * @return array{0: array{collect_individually: bool, collect_needle_individually: bool, min_collection_volume: string|null, collection_instructions: string|null, sample_type_id: int|null}, 1: list<int>}
     */
    private function collection(string $departmentCode, string $name, array $masters): array
    {
        [$tubeName, $needle, $ownNeedle, $ownTube] = self::EXAM_COLLECTION[$name]
            ?? [...(self::DEPARTMENT_COLLECTION[$departmentCode] ?? [null, false, false]), false];
        $sampleType = $this->sampleType($departmentCode, $name);
        $tube = $tubeName === null
            ? []
            : [$masters['tubes'][$tubeName] ?? throw new RuntimeException("Tube {$tubeName} is missing; run CollectionItemSeeder first.")];

        return [
            [
                'collect_individually' => $ownTube,
                'collect_needle_individually' => $ownNeedle,
                'min_collection_volume' => self::EXAM_NOTES[$name][0] ?? null,
                'collection_instructions' => self::EXAM_NOTES[$name][1] ?? null,
                'sample_type_id' => $sampleType === null
                    ? null
                    : ($masters['sampleTypes'][$sampleType] ?? throw new RuntimeException("Sample type {$sampleType} is missing; run ExamSetupMasterSeeder first.")),
            ],
            [...$tube, ...($needle ? $masters['needles'] : [])],
        ];
    }

    /**
     * The sample type named in the exam's name, else Blood for the blood departments, Tissue for histopathology, else
     * none.
     */
    private function sampleType(string $departmentCode, string $name): ?string
    {
        foreach (self::SAMPLE_WORDS as $word => $sampleType) {
            if (str_contains($name, $word)) {
                return $sampleType;
            }
        }

        return match (true) {
            in_array($departmentCode, self::BLOOD_DEPARTMENTS, true) => ExamSetupMasterSeeder::BLOOD,
            $departmentCode === 'HIST' => ExamSetupMasterSeeder::TISSUE,
            default => null,
        };
    }

    /**
     * Its department's demo report group, else its own page.
     *
     * @param  array<string, int>  $reportGroups  name => id
     * @return array{report_type: ReportType, report_group_id: int|null}
     */
    private function report(string $departmentCode, array $reportGroups): array
    {
        $group = ExamSetupMasterSeeder::REPORT_GROUPS[$departmentCode][0] ?? null;

        return $group === null
            ? ['report_type' => ReportType::Single, 'report_group_id' => null]
            : ['report_type' => ReportType::Group, 'report_group_id' => $reportGroups[$group]];
    }

    /**
     * @return array<string, array<string, int>> department code => [test name => rate in taka]
     */
    private function catalog(): array
    {
        return [
            'HAEM' => [
                'Complete Blood Count (CBC)' => 400, 'Haemoglobin (Hb%)' => 150, 'ESR' => 150, 'TC, DC' => 250,
                'Platelet Count' => 200, 'Reticulocyte Count' => 300, 'Peripheral Blood Film (PBF)' => 400,
                'Bleeding Time & Clotting Time' => 200, 'Prothrombin Time (PT)' => 600, 'APTT' => 700, 'INR' => 600,
                'D-Dimer' => 2000, 'Fibrinogen' => 1200, 'Bone Marrow Study' => 4000, 'Hb Electrophoresis' => 2500,
                'Total Eosinophil Count' => 250, 'Total Circulating Eosinophil' => 250, 'G6PD' => 1200,
                'Sickling Test' => 400, 'Osmotic Fragility Test' => 800, 'Malarial Parasite (MP)' => 300,
                'LE Cell' => 500, 'Factor VIII Assay' => 4500, 'Factor IX Assay' => 4500, 'Red Cell Indices' => 300,
                'Packed Cell Volume (PCV)' => 150,
            ],
            'BIOC' => [
                'Fasting Blood Sugar' => 150, 'Random Blood Sugar' => 150, 'Blood Sugar 2 Hours ABF' => 150,
                'Oral Glucose Tolerance Test (OGTT)' => 400, 'HbA1c' => 1000, 'Serum Creatinine' => 350,
                'Blood Urea' => 350, 'Blood Urea Nitrogen (BUN)' => 350, 'Serum Uric Acid' => 400,
                'Serum Electrolytes' => 900, 'Serum Sodium' => 300, 'Serum Potassium' => 300, 'Serum Chloride' => 300,
                'Serum Bicarbonate' => 300, 'Serum Calcium' => 400, 'Ionized Calcium' => 600, 'Serum Phosphate' => 400,
                'Serum Magnesium' => 600, 'Lipid Profile' => 1200, 'Total Cholesterol' => 350, 'Serum Triglyceride' => 400,
                'HDL Cholesterol' => 450, 'LDL Cholesterol' => 450, 'SGPT (ALT)' => 350, 'SGOT (AST)' => 350,
                'Serum Bilirubin (Total)' => 300, 'Serum Bilirubin (Direct)' => 300, 'Alkaline Phosphatase' => 400,
                'Gamma GT' => 600, 'Serum Total Protein' => 400, 'Serum Albumin' => 400, 'Albumin/Globulin Ratio' => 500,
                'Liver Function Test' => 1800, 'Renal Function Test' => 1500, 'Serum Amylase' => 800,
                'Serum Lipase' => 1000, 'CPK' => 800, 'CK-MB' => 1000, 'Troponin I' => 1800, 'Troponin T' => 2200,
                'LDH' => 700, 'Serum Iron' => 800, 'TIBC' => 900, 'Serum Ferritin' => 1200, 'Vitamin D (25-OH)' => 3500,
                'Vitamin B12' => 2200, 'Folic Acid' => 2200, 'Homocysteine' => 2500, 'CRP' => 600, 'hs-CRP' => 1200,
                'Procalcitonin' => 3500, 'Arterial Blood Gas (ABG)' => 2500, 'Serum Lactate' => 1000,
                'Plasma Ammonia' => 1500, 'Urine Microalbumin' => 800, 'Urine Albumin/Creatinine Ratio' => 900,
                '24 Hours Urinary Protein' => 700, 'Urine Creatinine' => 400, 'Creatinine Clearance' => 800,
                'Serum Osmolality' => 1000, 'Serum Lithium' => 1200, 'Serum Digoxin' => 2000,
                'Serum Valproic Acid' => 2500, 'Serum Zinc' => 1500,
            ],
            'MICR' => [
                ...$this->combine('Culture & Sensitivity', [
                    'Urine', 'Blood', 'Stool', 'Sputum', 'Pus', 'Throat Swab', 'Wound Swab', 'CSF', 'Pleural Fluid',
                    'Ascitic Fluid', 'Synovial Fluid', 'High Vaginal Swab', 'Semen', 'Ear Swab', 'Eye Swab',
                    'Catheter Tip', 'Tracheal Aspirate', 'Bile',
                ], 1000, of: true),
                'Blood Culture (Automated)' => 2000, 'Gram Stain' => 300, 'AFB Stain (Sputum)' => 300,
                'Fungal Culture' => 1500, 'KOH Mount' => 400, 'India Ink Preparation' => 400,
            ],
            'IMMU' => [
                'ANA' => 1500, 'Anti-dsDNA' => 2000, 'RA Factor' => 600, 'Anti-CCP' => 2500, 'ASO Titre' => 600,
                'Complement C3' => 1500, 'Complement C4' => 1500, 'Total IgE' => 1800, 'IgG' => 1500, 'IgA' => 1500,
                'IgM' => 1500, 'ANCA (p & c)' => 3500, 'Anti-TPO' => 2000, 'Anti-Thyroglobulin' => 2000,
                'HLA-B27' => 4000, 'Allergy Panel' => 6000, 'Anti-Phospholipid Antibody' => 3000,
                'Anti-Cardiolipin Antibody' => 2500, 'Beta-2 Microglobulin' => 2500,
            ],
            'SERO' => [
                'HBsAg' => 500, 'Anti-HBs' => 800, 'HBeAg' => 1000, 'Anti-HBe' => 1000, 'Anti-HBc (Total)' => 1000,
                'Anti-HBc IgM' => 1200, 'Anti-HCV' => 900, 'HIV I & II' => 800, 'VDRL' => 300, 'TPHA' => 600,
                'Widal Test' => 400, 'Typhidot' => 800, 'Dengue NS1 Antigen' => 1000, 'Dengue IgG/IgM' => 1200,
                'Chikungunya IgM' => 1500, 'Febrile Antigen' => 600, 'Brucella Antibody' => 800,
                'Leptospira IgM' => 1500, 'H. pylori Antibody' => 1000, 'H. pylori Stool Antigen' => 1200,
                ...$this->combine('Toxoplasma', ['IgG', 'IgM'], 1000),
                ...$this->combine('Rubella', ['IgG', 'IgM'], 1000),
                ...$this->combine('CMV', ['IgG', 'IgM'], 1100),
                ...$this->combine('HSV', ['IgG', 'IgM'], 1100),
                'ICT for Malaria' => 500, 'ICT for Kala-azar' => 600, 'ICT for TB' => 600, 'Mantoux Test' => 300,
                'Anti-HEV IgM' => 1200, 'Anti-HAV IgM' => 1200, 'COVID-19 Rapid Antigen' => 500,
            ],
            'HIST' => [
                'Histopathology (Small Biopsy)' => 1500, 'Histopathology (Medium Specimen)' => 2500,
                'Histopathology (Large Specimen)' => 3500,
                ...$this->combine('Histopathology', [
                    'Appendix', 'Gall Bladder', 'Uterus', 'Cervix', 'Breast Lump', 'Thyroid', 'Lymph Node', 'Prostate',
                    'Endometrial Curettage', 'Skin', 'Kidney', 'Liver', 'Stomach', 'Colon', 'Placenta', 'Ovary',
                ], 2500, of: true),
                'Frozen Section' => 5000, 'IHC (ER, PR, HER2)' => 8000, 'Ki-67' => 4000,
            ],
            'FNAC' => [
                ...$this->combine('FNAC', ['Thyroid', 'Breast', 'Lymph Node', 'Salivary Gland', 'Soft Tissue Swelling'], 1500, of: true),
                'USG Guided FNAC' => 3000,
            ],
            'CYTO' => [
                'Pap Smear' => 800, 'Liquid Based Cytology' => 2000,
                ...$this->combine('Fluid Cytology', ['Pleural Fluid', 'Ascitic Fluid', 'CSF'], 900, of: true),
                'Sputum for Malignant Cells' => 800, 'Urine for Malignant Cells' => 800,
            ],
            'CLIN' => [
                'Urine R/M/E' => 200, 'Stool R/M/E' => 200, 'Stool for Occult Blood Test' => 300,
                'Stool for Reducing Substance' => 300, 'Urine Pregnancy Test' => 200, 'Urine for Bence Jones Protein' => 500,
                'Semen Analysis' => 600, 'CSF Study' => 800, 'Pleural Fluid Study' => 800, 'Ascitic Fluid Study' => 800,
                'Synovial Fluid Study' => 800, 'Urine Ketone Bodies' => 200, 'Urine Sugar' => 100,
                'Urine Bile Salt & Bile Pigment' => 200, 'Stool Hanging Drop' => 300,
            ],
            'HORM' => [
                'TSH' => 700, 'FT3' => 700, 'FT4' => 700, 'T3' => 600, 'T4' => 600, 'Prolactin' => 900, 'LH' => 900,
                'FSH' => 900, 'Estradiol (E2)' => 1000, 'Progesterone' => 1000, 'Testosterone' => 1200,
                'Free Testosterone' => 2000, 'Beta-hCG' => 1000, 'AMH' => 3500, 'Cortisol (Morning)' => 1200,
                'Cortisol (Evening)' => 1200, 'ACTH' => 2500, 'Growth Hormone' => 1800, 'Fasting Insulin' => 1500,
                'C-Peptide' => 1800, 'PTH' => 2000, 'DHEA-S' => 2000, '17-OH Progesterone' => 2500, 'SHBG' => 2000,
                'Aldosterone' => 3000, 'Plasma Renin Activity' => 3500, 'Calcitonin' => 3000, 'Thyroglobulin' => 2500,
                'PSA (Total)' => 1200, 'PSA (Free)' => 1500, 'CEA' => 1500, 'CA-125' => 1800, 'CA 19-9' => 1800,
                'CA 15-3' => 1800, 'AFP' => 1500,
            ],
            'MOLB' => [
                'HBV DNA (Quantitative)' => 6000, 'HCV RNA (Quantitative)' => 7000, 'HCV Genotyping' => 12000,
                'HIV RNA Viral Load' => 8000, 'GeneXpert MTB/RIF' => 3500, 'COVID-19 RT-PCR' => 2500,
                'HPV DNA' => 6000, 'BCR-ABL (Qualitative)' => 9000, 'BCR-ABL (Quantitative)' => 12000,
                'JAK2 V617F Mutation' => 8000, 'Thalassemia Mutation Analysis' => 10000, 'HLA Typing' => 15000,
                'Dengue RT-PCR' => 3500, 'CMV DNA PCR' => 6000, 'EBV DNA PCR' => 6000, 'Chikungunya RT-PCR' => 3500,
                'Factor V Leiden Mutation' => 8000,
            ],
            'XRAY' => [
                'X-Ray Chest P/A View' => 500, 'X-Ray Chest Lateral View' => 500,
                ...$this->combine('X-Ray', [
                    'Skull', 'Cervical Spine', 'Thoracic Spine', 'Lumbo-Sacral Spine', 'Pelvis', 'Hip Joint',
                    'Knee Joint', 'Ankle Joint', 'Foot', 'Shoulder Joint', 'Elbow Joint', 'Wrist Joint', 'Hand',
                    'Femur', 'Tibia-Fibula', 'Humerus', 'Forearm', 'Mandible', 'Clavicle', 'Soft Tissue Neck',
                ], 0, suffixes: ['A/P View' => 500, 'Lateral View' => 500, 'A/P & Lateral View' => 800]),
                'X-Ray PNS O/M View' => 500, 'X-Ray KUB' => 600, 'X-Ray Abdomen Erect' => 600,
                'X-Ray Mastoid (Both)' => 900, 'Intravenous Urogram (IVU)' => 4000, 'Barium Swallow' => 3000,
                'Barium Meal' => 3500, 'Barium Enema' => 4000, 'Hysterosalpingogram (HSG)' => 4000,
                'Micturating Cystourethrogram (MCU)' => 4000, 'Fistulogram' => 3500, 'OPG' => 800,
                'Mammography (Both Breasts)' => 3000,
            ],
            'USG' => [
                'USG of Whole Abdomen' => 2000, 'USG of Upper Abdomen' => 1500, 'USG of Lower Abdomen' => 1500,
                'USG of KUB' => 1500, 'USG of KUB with PVR' => 1800, 'USG Pregnancy Profile' => 1500,
                'USG Anomaly Scan' => 3500, 'USG of Thyroid' => 1500, 'USG of Both Breasts' => 2000,
                'USG of Scrotum' => 1800, 'Transvaginal Sonography (TVS)' => 2500, 'Follicular Study' => 1500,
                'USG of Soft Tissue' => 1200, 'USG of Neck' => 1500, 'USG of Hepatobiliary System' => 1500,
                'Transrectal USG (TRUS)' => 3000, 'USG Musculoskeletal' => 2000,
                ...$this->combine('Color Doppler', [
                    'Carotid', 'Renal Artery', 'Lower Limb Arterial', 'Lower Limb Venous', 'Upper Limb Arterial',
                    'Upper Limb Venous', 'Obstetric', 'Scrotal', 'Portal Vein',
                ], 3500, of: true),
            ],
            'CT' => [
                ...$this->combine('CT Scan', [
                    'Brain', 'Head & Neck', 'PNS', 'Orbit', 'Temporal Bone', 'Chest', 'Whole Abdomen', 'Upper Abdomen',
                    'KUB', 'Pelvis', 'Cervical Spine', 'Thoracic Spine', 'Lumbar Spine', 'Neck',
                ], 0, of: true, suffixes: ['(Plain)' => 4000, '(With Contrast)' => 7000]),
                'HRCT Chest' => 6000, 'CT Urogram' => 9000, 'CT Virtual Colonoscopy' => 12000, 'CT Guided Biopsy' => 10000,
                ...$this->combine('CT Angiogram', ['Brain', 'Coronary', 'Pulmonary', 'Renal', 'Lower Limb', 'Aorta'], 15000, of: true),
            ],
            'MRI' => [
                ...$this->combine('MRI', [
                    'Brain', 'Orbit', 'Pituitary', 'IAM', 'Cervical Spine', 'Dorsal Spine', 'Lumbo-Sacral Spine',
                    'Shoulder Joint', 'Knee Joint', 'Hip Joint', 'Ankle Joint', 'Wrist Joint', 'Elbow Joint', 'Pelvis',
                    'Whole Abdomen', 'Breast', 'Neck', 'Prostate',
                ], 0, of: true, suffixes: ['(Plain)' => 8000, '(With Contrast)' => 12000]),
                'MRI Whole Spine Screening' => 10000, 'MRCP' => 10000, 'MR Angiogram (Brain)' => 12000,
                'MR Venogram (Brain)' => 12000, 'MR Spectroscopy' => 15000, 'MRI Fistulogram' => 12000,
            ],
            'ECG' => [
                'ECG (12 Lead)' => 400, 'ECG Rhythm Strip' => 300, 'Exercise Tolerance Test (ETT)' => 3000,
                'Holter Monitoring (24 Hours)' => 4000, 'Holter Monitoring (48 Hours)' => 6000,
                'Ambulatory BP Monitoring (ABPM)' => 3000,
            ],
            'ECHO' => [
                '2D Echocardiography' => 2500, 'Color Doppler Echocardiography' => 3000, 'Fetal Echocardiography' => 4000,
                'Transesophageal Echocardiography (TEE)' => 6000, 'Stress Echocardiography' => 7000,
                'Paediatric Echocardiography' => 3000,
            ],
            'ENDO' => [
                'Upper GI Endoscopy' => 3500, 'Colonoscopy' => 7000, 'Sigmoidoscopy' => 4000, 'Proctoscopy' => 1500,
                'ERCP' => 20000, 'Bronchoscopy' => 10000, 'Endoscopic Biopsy' => 2000, 'Endoscopic Polypectomy' => 10000,
                'Capsule Endoscopy' => 40000,
            ],
            'EEG' => [
                'EEG (Routine)' => 2500, 'Sleep EEG' => 3500, 'Video EEG' => 8000, 'Nerve Conduction Study (NCS)' => 4000,
                'EMG' => 4000, 'Visual Evoked Potential (VEP)' => 3000, 'BERA' => 3500,
            ],
            'PFT' => [
                'Spirometry' => 1200, 'Spirometry with Bronchodilator' => 1800, 'DLCO' => 3000,
                'Lung Volume Study' => 3000, 'Peak Expiratory Flow Rate' => 300, 'Polysomnography' => 15000,
            ],
        ];
    }

    /**
     * Expands a test family across sites, e.g. "Culture & Sensitivity of Urine" or "MRI of Brain (Plain)".
     *
     * @param  list<string>  $sites
     * @param  array<string, int>  $suffixes  suffix => rate in taka; overrides `$rateInTaka` when given
     * @return array<string, int>
     */
    private function combine(string $prefix, array $sites, int $rateInTaka, bool $of = false, array $suffixes = []): array
    {
        $tests = [];

        foreach ($sites as $site) {
            $base = $of ? "{$prefix} of {$site}" : "{$prefix} {$site}";

            if ($suffixes === []) {
                $tests[$base] = $rateInTaka;

                continue;
            }

            foreach ($suffixes as $suffix => $suffixRate) {
                $tests["{$base} {$suffix}"] = $suffixRate;
            }
        }

        return $tests;
    }
}
