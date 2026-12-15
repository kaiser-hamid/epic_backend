<?php

namespace Modules\Shared\Notification\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Notification\Enums\SmsStatus;
use Modules\Shared\Notification\Models\SmsLog;

/**
 * @extends Factory<SmsLog>
 */
final class SmsLogFactory extends Factory
{
    protected $model = SmsLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'phone' => fake()->regexify('01[3-9][0-9]{8}'),
            'message' => fake()->sentence(),
            'purpose' => 'sh.billing.invoice_confirmation',
            'status' => SmsStatus::Queued,
            'attempts' => 0,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (): array => [
            'status' => SmsStatus::Sent,
            'provider' => 'sms_net_bd',
            'provider_reference' => (string) fake()->randomNumber(6),
            'attempts' => 1,
            'sent_at' => now(),
        ]);
    }

    public function failed(string $errorCode = '417', string $errorMessage = 'Insufficient balance'): static
    {
        return $this->state(fn (): array => [
            'status' => SmsStatus::Failed,
            'provider' => 'sms_net_bd',
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'attempts' => 1,
            'failed_at' => now(),
        ]);
    }
}
