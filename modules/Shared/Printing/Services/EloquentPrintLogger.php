<?php

namespace Modules\Shared\Printing\Services;

use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Printing\Exceptions\ReprintReasonRequired;
use Modules\Shared\Printing\Models\PrintLog;

/**
 * Prints of one document of one record are serialized with a Postgres transaction-level advisory lock, so two
 * first prints at the same moment cannot both be logged as the original. The lock is held until the caller's
 * transaction commits (a cache lock would be released before that, while the first print is still invisible to
 * the second). It locks no business row, so it never blocks other writes to the record.
 */
final class EloquentPrintLogger implements PrintLogger
{
    public function record(BackedEnum $documentType, Model $printable, User $printedBy, ?string $reprintReason = null, int $copies = 1): PrintLog
    {
        return DB::transaction(function () use ($documentType, $printable, $printedBy, $reprintReason, $copies): PrintLog {
            $this->serializePrintsOf($documentType, $printable);

            $isReprint = $this->printsOf($documentType, $printable)->exists();

            if ($isReprint && blank($reprintReason)) {
                throw new ReprintReasonRequired;
            }

            return PrintLog::create([
                'document_type' => $documentType->value,
                'printable_type' => $printable->getMorphClass(),
                'printable_id' => $printable->getKey(),
                'printed_by' => $printedBy->getKey(),
                'printed_at' => now(),
                'copies' => max(1, $copies),
                'is_reprint' => $isReprint,
                'reprint_reason' => $isReprint ? $reprintReason : null,
            ]);
        });
    }

    /**
     * SQLite (tests) has a single writer and no advisory locks, so there is nothing to serialize there.
     */
    private function serializePrintsOf(BackedEnum $documentType, Model $printable): void
    {
        $connection = PrintLog::query()->getConnection();

        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $connection->select('select pg_advisory_xact_lock(hashtext(?))', [
            "print:{$documentType->value}:{$printable->getMorphClass()}:{$printable->getKey()}",
        ]);
    }

    public function printCount(BackedEnum $documentType, Model $printable): int
    {
        return $this->printsOf($documentType, $printable)->count();
    }

    /**
     * @return Builder<PrintLog>
     */
    private function printsOf(BackedEnum $documentType, Model $printable): Builder
    {
        return PrintLog::query()
            ->where('document_type', $documentType->value)
            ->where('printable_type', $printable->getMorphClass())
            ->where('printable_id', $printable->getKey());
    }
}
