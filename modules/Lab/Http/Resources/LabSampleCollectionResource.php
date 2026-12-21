<?php

namespace Modules\Lab\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Lab\Data\LabSampleCollectionView;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Patient\Data\PatientSummary;

/**
 * A bill's Sample Collection screen. Each tube adds `is_urgent` (one of its exams is billed urgent), `due_at` (a later
 * tube's guide time), `label_print_count`, and `label_command`: the printer commands of a label just printed, else
 * null.
 *
 * @property LabSampleCollectionView $resource
 */
final class LabSampleCollectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $view = $this->resource;

        return [
            'order' => ['id' => $view->order->id, 'status' => $view->order->status->value],
            'invoice' => [
                'id' => $view->invoice->id,
                'invoice_no' => $view->invoice->invoiceNo,
                'status' => $view->invoice->status->value,
                'billed_at' => $view->invoice->billedAt->toIso8601String(),
                'delivery_at' => $view->invoice->deliveryAt?->toIso8601String(),
                'referred_by' => $view->invoice->isSelfReferral ? null : $view->invoice->referredBy,
                'remarks' => $view->invoice->remarks,
            ],
            'patient' => self::patient($view->patient),
            'samples' => $view->samples->map(fn (LabSample $sample): array => [
                ...LabSampleResource::make($sample)->toArray($request),
                'is_urgent' => $sample->tests->contains(fn (LabTest $test): bool => in_array($test->billing_item_id, $view->urgentItemIds, true)),
                'due_at' => ($view->dueAt[$sample->id] ?? null)?->toIso8601String(),
                'label_print_count' => $view->printCounts[$sample->id] ?? 0,
                'label_command' => ($view->labelCommands[$sample->id] ?? '') === '' ? null : $view->labelCommands[$sample->id],
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function patient(?PatientSummary $patient): ?array
    {
        return $patient === null ? null : [
            'id' => $patient->id,
            'patient_no' => $patient->patientNo,
            'name' => $patient->name,
            'gender' => $patient->gender?->value,
            'age_label' => $patient->ageLabel(),
            'phone' => $patient->phone,
        ];
    }
}
