<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What a row of the Discount approvals list asks the cash in-charge to decide. `InvoiceDiscount`: a bill's own
 * discount, saved under a policy that needs approval. `ExamAdd`: the discount on the exams one Post Order Exam Add put
 * on a bill whose policy needs approval (General Patient's rates).
 */
enum DiscountApprovalType: string
{
    case InvoiceDiscount = 'invoice_discount';
    case ExamAdd = 'exam_add';

    public function label(): string
    {
        return match ($this) {
            self::InvoiceDiscount => 'Bill discount',
            self::ExamAdd => 'Exam Add',
        };
    }
}
