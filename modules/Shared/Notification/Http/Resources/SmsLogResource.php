<?php

namespace Modules\Shared\Notification\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Notification\Models\SmsLog;

/**
 * One logged SMS. `status` (`SmsStatus`): `queued` until the `sms` queue sends it, then `sent` (with `provider` and
 * its `provider_reference`) or `failed` (with `error_code` and `error_message`: the provider's code such as `417`,
 * or `INVALID_PHONE`, `SMS_PROVIDER_UNAVAILABLE`, `SEND_FAILED`). `provider` `log` means nothing was really sent.
 * `subject` is the record it is about (`type` a morph alias such as `sh.billing`, `label` e.g. the invoice no), or
 * null. `created_at` is when it was queued.
 *
 * @mixin SmsLog
 */
final class SmsLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'message' => $this->message,
            'purpose' => $this->purpose,
            'subject' => $this->subject_type === null ? null : [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
                'label' => $this->subject_label,
            ],
            'status' => $this->status->value,
            'provider' => $this->provider,
            'provider_reference' => $this->provider_reference,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'attempts' => $this->attempts,
            'created_at' => $this->created_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'failed_at' => $this->failed_at?->toIso8601String(),
        ];
    }
}
