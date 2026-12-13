<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Printing\Data\PdfDocument;
use Modules\Shared\Printing\Data\PdfPageSetup;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\DepartmentRoom;

/**
 * Builds the bill PDF printed at the counter, laid out like the paper bill and printed on the pre-printed pad
 * (A5, 148 × 210 mm; the top and bottom 27 mm hold the pad's own header and QR footer, so nothing is drawn there).
 *
 * One print is the Customer Copy (every line with its price, the totals, the payment and the amount in words),
 * then one Lab Copy with every Lab and Outsourcing test ("Department: Pathology (Sample Collection)"), then one
 * Non-Lab Copy per other department on the bill ("Department: X-Ray (Room no.: 602)", the room in the bill's
 * branch). The later copies repeat the header and list their lines without prices; urgent delivery items and
 * consumables print on the Customer Copy only, the consumables (needles, containers) at the bottom of its lines. An urgent line says "(Urgent)", and a line ready after the bill's
 * delivery time shows its own ("(delivery time: 18/10/2026 08:00pm)"). Recording the print is the caller's job.
 */
final class InvoicePrintBuilder
{
    private const string LAB_DEPARTMENT = 'Pathology (Sample Collection)';

    private const string BILL_DATE = 'd/m/y h:i A';

    /** "31/12/2026 04:30pm", as the bill form and the bill page show it. */
    private const string DELIVERY_DATE = 'd/m/Y h:ia';

    private const string PRINTED_AT = 'd/m/Y h:i:s A';

    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
        private readonly ShowInvoice $showInvoice,
        private readonly TakaInWords $takaInWords,
    ) {}

    /**
     * @param  bool  $isDuplicate  printed before; the header says "Duplicate Copy" instead of "Original Copy"
     * @param  bool  $isPreview  not a print: the header says "Preview" and nothing is logged
     * @param  bool  $customerCopyOnly  only the Customer Copy, without the Lab and Non-Lab Copies
     * @param  int|null  $addedInChangeId  the Lab and Non-Lab Copies list only the lines this Exam Add put on the bill
     */
    public function build(
        Billing $billing,
        bool $isDuplicate = false,
        bool $isPreview = false,
        bool $customerCopyOnly = false,
        ?int $addedInChangeId = null,
    ): PdfDocument {
        $billing = $this->showInvoice->get($billing)->loadMissing(['items.testItem.department', 'payments.receiver']);

        $content = $this->pdfRenderer->render('billing::invoice', [
            'header' => $this->header($billing, $isDuplicate, $isPreview),
            'customerCopy' => $this->customerCopy($billing),
            'copies' => $customerCopyOnly ? [] : $this->copies($billing, $addedInChangeId),
        ], new PdfPageSetup(
            width: 148,
            height: 210,
            marginTop: 27,
            marginBottom: 27,
            marginLeft: 10,
            marginRight: 10,
        ));

        return new PdfDocument($content, "INV-{$billing->invoice_no}.pdf");
    }

    /**
     * What every copy repeats at the top and bottom.
     *
     * @return array<string, mixed>
     */
    private function header(Billing $billing, bool $isDuplicate, bool $isPreview): array
    {
        $patient = $billing->patient;
        $referral = $billing->referral;

        return [
            'printed_at' => now()->format(self::PRINTED_AT),
            'billed_at' => $billing->billed_at->format(self::BILL_DATE),
            'invoice_no' => $billing->invoice_no,
            'patient_no' => $patient->patient_no,
            'copy_status' => match (true) {
                $isPreview => 'Preview',
                $isDuplicate => 'Duplicate Copy',
                default => 'Original Copy',
            },
            'name' => mb_strtoupper(trim(($patient->title?->label() ?? '').' '.$patient->name)),
            'age' => $patient->ageLabel(),
            'gender' => $patient->gender?->label(),
            'phone' => $patient->phone,
            'referred_by' => $referral === null ? null : ($referral->is_self_referral ? 'Self' : $this->doctor($referral->doctor)),
            'staff_code' => $referral?->referredByStaff?->employee_id,
            'remarks' => $referral?->remark,
            'delivery_at' => $billing->delivery_at?->format(self::DELIVERY_DATE),
            'is_paid' => $billing->dueAmount() === 0,
            'stamp' => match (true) {
                $billing->status === BillingStatus::Cancelled => 'CANCELLED',
                $billing->dueAmount() === 0 => 'PAID',
                default => 'DUE',
            },
            'prepared_by' => $billing->creator?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function customerCopy(Billing $billing): array
    {
        return [
            'items' => $this->lines($billing, $billing->activeItems()->sortBy(
                fn (BillingItem $item): int => $item->item_kind === TestItemKind::Consumable ? 1 : 0,
            ), withPrice: true),
            'item_total' => $this->taka($billing->subtotal_amount),
            'discount' => $this->taka($billing->discount_amount),
            'payable' => $this->taka($billing->amount),
            'paid' => $this->taka($billing->paid_amount + $billing->refundedAmount()),
            'refunded' => $billing->refundedAmount() > 0 ? $this->taka($billing->refundedAmount()) : null,
            'due' => $this->taka($billing->dueAmount()),
            'refund_due' => $billing->refundDueAmount() > 0 ? $this->taka($billing->refundDueAmount()) : null,
            'in_words' => $this->takaInWords->format($billing->amount),
            'collections' => $billing->payments->sortBy('id')->map(fn (BillingPayment $payment): array => [
                'label' => $payment->kind->label(),
                'by' => mb_strtoupper($payment->receiver === null ? $payment->method->label() : $payment->receiver->name),
                'at' => $payment->received_at->format(self::BILL_DATE),
                'amount' => ($payment->kind === BillingPaymentKind::Refund ? '-' : '').$this->taka($payment->amount),
            ])->values()->all(),
        ];
    }

    /**
     * The copies after the Customer Copy: the Lab Copy when the bill has items of a test type collected in the lab
     * (Lab, Outsourcing), then one Non-Lab Copy per other department in the order the department first appears on
     * the bill. The line's billed test type and kind decide, not today's catalog; urgent delivery items and
     * consumables are left out.
     *
     * @return list<array{title: string, department: string, items: list<array<string, ?string>>}>
     */
    private function copies(Billing $billing, ?int $addedInChangeId): array
    {
        [$nonLabItems, $labItems] = $billing->activeItems()
            ->filter(fn (BillingItem $item): bool => $addedInChangeId === null || $item->added_in_change_id === $addedInChangeId)
            ->reject(fn (BillingItem $item): bool => $item->item_kind->printsOnCustomerCopyOnly())
            ->partition(fn (BillingItem $item): bool => ! $item->test_type->printsOnLabCopy());

        $copies = [];

        if ($labItems->isNotEmpty()) {
            $copies[] = [
                'title' => 'Lab Copy',
                'department' => self::LAB_DEPARTMENT,
                'items' => $this->lines($billing, $labItems, withPrice: false),
            ];
        }

        if ($nonLabItems->isEmpty()) {
            return $copies;
        }

        $rooms = DepartmentRoom::query()->where('branch_id', $billing->branch_id)->pluck('room_no', 'department_id');

        foreach ($nonLabItems->groupBy(fn (BillingItem $item): int => $item->testItem->department_id) as $departmentId => $items) {
            $copies[] = [
                'title' => 'Non-Lab Copy',
                'department' => $this->withRoom($items->first()->testItem->department->name, $rooms->get($departmentId)),
                'items' => $this->lines($billing, $items, withPrice: false),
            ];
        }

        return $copies;
    }

    /**
     * "X-Ray (Room no.: 602)", or just the name when the branch has no room for it.
     */
    private function withRoom(string $name, ?string $roomNo): string
    {
        return $roomNo === null ? $name : "{$name} (Room no.: {$roomNo})";
    }

    /**
     * Each line's code, title and price. The title adds the quantity, "(Urgent)" for an urgent line, and the line's
     * own delivery time when it is ready after the bill's.
     *
     * @param  iterable<BillingItem>  $items
     * @return list<array<string, ?string>>
     */
    private function lines(Billing $billing, iterable $items, bool $withPrice): array
    {
        $lines = [];

        foreach ($items as $item) {
            $title = $item->testItem->name.($item->quantity > 1 ? " ×{$item->quantity}" : '');

            if ($item->delivery_status === DeliveryStatus::Urgent) {
                $title .= ' (Urgent)';
            }

            if ($item->deliversAfter($billing->delivery_at)) {
                $title .= ' (delivery time: '.$item->delivery_at?->format(self::DELIVERY_DATE).')';
            }

            $lines[] = [
                'code' => $item->testItem->code,
                'name' => $title,
                'price' => $withPrice ? $this->taka($item->amount) : null,
            ];
        }

        return $lines;
    }

    /**
     * "(X111772) DR. MD. SAIFUL ISLAM, Mirpur, Dhaka": the doctor's code, name and address.
     */
    private function doctor(?Doctor $doctor): ?string
    {
        if ($doctor === null) {
            return null;
        }

        return trim("({$doctor->code}) ".mb_strtoupper($doctor->name).($doctor->address ? ", {$doctor->address}" : ''));
    }

    private function taka(int $paisa): string
    {
        return number_format($paisa / 100, 2);
    }
}
