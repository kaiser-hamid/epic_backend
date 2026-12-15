<?php

namespace Modules\Shared\Notification\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Notification\Database\Factories\SmsLogFactory;
use Modules\Shared\Notification\Enums\SmsStatus;

/**
 * Every SMS the ERP sends, one row per message, written before it is queued and updated by the `SendSms` job only.
 * `purpose` holds a module-prefixed enum value (e.g. `sh.billing.invoice_confirmation`); `subject_type` a morph alias of the
 * record the SMS is about, with `subject_label` its human-facing number (e.g. the invoice no) kept as a snapshot so
 * the log never joins another module's tables.
 */
#[Table('sh_sms_logs')]
#[Fillable([
    'branch_id', 'phone', 'message', 'purpose', 'subject_type', 'subject_id', 'subject_label', 'status', 'provider',
    'provider_reference', 'error_code', 'error_message', 'attempts', 'sent_at', 'failed_at',
])]
#[UseFactory(SmsLogFactory::class)]
final class SmsLog extends Model
{
    /** @use HasFactory<SmsLogFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SmsStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
