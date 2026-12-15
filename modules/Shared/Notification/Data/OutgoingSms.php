<?php

namespace Modules\Shared\Notification\Data;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * One SMS to send and log. `branchId` is the branch it is sent for (whose staff see it in the SMS log). `purpose` is a
 * module-owned backed enum with a module-prefixed value (e.g. `sh.billing.invoice_confirmation`). `subject` is the
 * record the SMS is about, with `subjectLabel` its human-facing number (e.g. the invoice no) shown in the log.
 */
final readonly class OutgoingSms
{
    public function __construct(
        public int $branchId,
        public string $phone,
        public string $message,
        public BackedEnum $purpose,
        public ?Model $subject = null,
        public ?string $subjectLabel = null,
    ) {}
}
