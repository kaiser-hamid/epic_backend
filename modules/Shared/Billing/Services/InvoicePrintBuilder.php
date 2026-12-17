<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Validation\ValidationException;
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
 *
 * Money Receipt prints a chosen part of it (the legacy "Print Foil / Department Requisition Slip"): each copy has a
 * key (`customer`, `lab`, `department:{id}`) and `availableCopies()` lists the bill's copies with their tests.
 */
final class InvoicePrintBuilder
{
    public const string CUSTOMER_COPY = 'customer';

    public const string LAB_COPY = 'lab';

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
     * @param  list<string>|null  $only  the copies to print, by key (`availableCopies()`); null prints them all
     */
    public function build(
        Billing $billing,
        bool $isDuplicate = false,
        bool $isPreview = false,
        bool $customerCopyOnly = false,
        ?int $addedInChangeId = null,
        ?array $only = null,
    ): PdfDocument {
        $billing = $this->load($billing);
        $copies = $customerCopyOnly ? [] : $this->copies($billing, $addedInChangeId);

        if ($only !== null) {
            $copies = array_values(array_filter($copies, fn (array $copy): bool => in_array($copy['key'], $only, true)));
        }

        $content = $this->pdfRenderer->render('billing::invoice', [
            'header' => $this->header($billing, $isDuplicate, $isPreview),
            'customerCopy' => $only === null || in_array(self::CUSTOMER_COPY, $only, true) ? $this->customerCopy($billing) : null,
            'copies' => $copies,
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
     * The copies the bill prints, in print order, each with its key and the tests it lists: the Customer Copy (every
     * line), the Lab Copy and one Non-Lab Copy per department.
     *
     * @return list<array{key: string, title: string, department: string|null, tests: list<string>}>
     */
    public function availableCopies(Billing $billing): array
    {
        $billing = $this->load($billing);
        $tests = fn (array $lines): array => array_map(fn (array $line): string => "{$line['code']} {$line['name']}", $lines);

        return [
            [
                'key' => self::CUSTOMER_COPY,
                'title' => 'Customer Copy',
                'department' => null,
                'tests' => $tests($this->customerCopy($billing)['items']),
            ],
            ...array_map(fn (array $copy): array => [
                'key' => $copy['key'],
                'title' => $copy['title'],
                'department' => $copy['department'],
                'tests' => $tests($copy['items']),
            ], $this->copies($billing, null)),
        ];
    }

    /**
     * Refuses copies the bill doesn't have (a department no longer on it).
     *
     * @param  list<string>|null  $only
     *
     * @throws ValidationException
     */
    public function ensureCopies(Billing $billing, ?array $only): void
    {
        if ($only === null) {
            return;
        }

        $unknown = array_diff($only, array_column($this->availableCopies($billing), 'key'));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['copies' => 'This copy is not on this invoice: '.implode(', ', $unknown).'.']);
        }
    }

    private function load(Billing $billing): Billing
    {
        return $this->showInvoice->get($billing)->loadMissing(['items.testItem.department', 'payments.receiver']);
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
            'remarks' => $billing->remarks,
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
            // A Health Package Entry bill names the package it sold.
            'health_package' => $billing->health_package_name,
            // A Corp. Pre-health Entry bill names the company the checkup is for.
            'corporate' => $billing->corporate_name,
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
     * @return list<array{key: string, title: string, department: string, items: list<array<string, ?string>>}>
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
                'key' => self::LAB_COPY,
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
                'key' => "department:{$departmentId}",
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
