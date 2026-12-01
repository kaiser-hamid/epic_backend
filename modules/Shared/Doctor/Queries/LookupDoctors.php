<?php

namespace Modules\Shared\Doctor\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Meilisearch\Exceptions\ApiException;
use Meilisearch\Exceptions\CommunicationException;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Support\Data\SearchLookupData;
use Psr\Log\LoggerInterface;

/**
 * Active doctors matching the search, for picking the referring doctor. Names match despite typos (search
 * index, see `config/scout.php`); an exact code match always comes first. Capped at 20 rows. When the search
 * service is down or its index is missing, it falls back to a plain "contains" match on code or name, so the
 * bill counter can still pick a doctor.
 */
final class LookupDoctors
{
    private const LIMIT = 20;

    public function __construct(private readonly LoggerInterface $logger) {}

    /**
     * @return Collection<int, Doctor>
     */
    public function get(SearchLookupData $data): Collection
    {
        try {
            $doctors = Doctor::search($data->search)->take(self::LIMIT)->get();
        } catch (CommunicationException|ApiException $exception) {
            $this->logger->warning('Doctor search index unavailable; falling back to a database match.', [
                'exception' => $exception->getMessage(),
            ]);

            $doctors = $this->containing($data->search);
        }

        $code = mb_strtoupper($data->search);

        return $doctors
            ->sortBy(fn (Doctor $doctor): int => mb_strtoupper($doctor->code) === $code ? 0 : 1)
            ->values();
    }

    /**
     * @return Collection<int, Doctor>
     */
    private function containing(string $search): Collection
    {
        return Doctor::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->whereLike('code', "%{$search}%")
                ->orWhereLike('name', "%{$search}%"))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get();
    }
}
