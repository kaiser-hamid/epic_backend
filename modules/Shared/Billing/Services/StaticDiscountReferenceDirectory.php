<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Contracts\DiscountReferenceDirectory;
use Modules\Shared\Billing\Data\DiscountReference;
use Modules\Shared\Billing\Enums\PatientType;

/**
 * Placeholder lists until corporate clients, directors and shareholders, sister concerns and vendors get their own
 * tables (plan Phase 3). The entries are sample data, not real contracts. Replace the binding in
 * `SharedServiceProvider` with a table-backed directory then; callers depend only on the contract.
 */
final class StaticDiscountReferenceDirectory implements DiscountReferenceDirectory
{
    private const int LIMIT = 20;

    /**
     * @var array<string, array<string, string>> patient type value => code => name
     */
    private const array REFERENCES = [
        'corporate' => [
            'CORP001' => 'Chattogram Port Logistics Ltd',
            'CORP002' => 'Karnaphuli Textile Mills Ltd',
            'CORP003' => 'Bay of Bengal Shipping Lines',
            'CORP004' => 'Patenga Steel Re-Rolling Mills',
            'CORP005' => 'Agrabad Commercial Bank PLC',
            'CORP006' => 'Halishahar Garments Ltd',
        ],
        'director' => [
            'DIR001' => 'Director One',
            'DIR002' => 'Director Two',
            'SHR001' => 'Shareholder One',
            'SHR002' => 'Shareholder Two',
            'SHR003' => 'Shareholder Three',
        ],
        'sister_concern' => [
            'SC001' => 'Epic Pharmaceuticals Ltd',
            'SC002' => 'Epic Properties Ltd',
            'SC003' => 'Epic Medical College',
            'SC004' => 'Epic Nursing Institute',
        ],
        'vendor' => [
            'VND001' => 'Medi Supply Traders',
            'VND002' => 'Lab Reagent House',
            'VND003' => 'City Cleaning Services',
            'VND004' => 'Secure Guard Services Ltd',
            'VND005' => 'Imaging Equipment Care Ltd',
        ],
    ];

    public function search(PatientType $patientType, string $search): array
    {
        $needle = mb_strtoupper(trim($search));
        $matches = [];

        foreach ($this->referencesOf($patientType) as $code => $name) {
            if (str_contains(mb_strtoupper($code), $needle) || str_contains(mb_strtoupper($name), $needle)) {
                $matches[] = new DiscountReference($code, $name);
            }
        }

        usort($matches, fn (DiscountReference $a, DiscountReference $b): int => [mb_strtoupper($b->code) === $needle, $a->name]
            <=> [mb_strtoupper($a->code) === $needle, $b->name]);

        return array_slice($matches, 0, self::LIMIT);
    }

    public function find(PatientType $patientType, string $code): ?DiscountReference
    {
        foreach ($this->referencesOf($patientType) as $referenceCode => $name) {
            if (strcasecmp($referenceCode, trim($code)) === 0) {
                return new DiscountReference($referenceCode, $name);
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function referencesOf(PatientType $patientType): array
    {
        return self::REFERENCES[$patientType->value] ?? [];
    }
}
