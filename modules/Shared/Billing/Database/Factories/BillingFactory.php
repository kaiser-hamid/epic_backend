<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Database\Factories\BranchFactory;
use Modules\Shared\Patient\Database\Factories\PatientMasterFactory;

/**
 * @extends Factory<Billing>
 */
final class BillingFactory extends Factory
{
    protected $model = Billing::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_no' => fake()->unique()->numerify('INV-########'),
            'patient_master_id' => PatientMasterFactory::new(),
            'branch_id' => BranchFactory::new(),
            'patient_type' => PatientType::General,
            'subtotal_amount' => 0,
            'amount' => 0,
            'paid_amount' => 0,
            'payment_method' => PaymentMethod::Cash,
            'payment_status' => PaymentStatus::Paid,
            'status' => BillingStatus::Active,
            'billed_at' => now(),
            'delivery_at' => now()->addHours(6),
            'created_by' => User::factory(),
        ];
    }

    /**
     * An online bill whose payment link was texted, with nothing paid yet.
     */
    public function awaitingOnlinePayment(): static
    {
        return $this->state([
            'paid_amount' => 0,
            'payment_method' => PaymentMethod::Online,
            'payment_status' => PaymentStatus::AwaitingPayment,
            'gateway_reference' => fake()->unique()->bothify('LINK-##########'),
        ]);
    }
}
