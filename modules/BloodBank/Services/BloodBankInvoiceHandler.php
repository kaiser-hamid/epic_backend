<?php

namespace Modules\BloodBank\Services;

use LogicException;
use Modules\BloodBank\Actions\OpenCaseForInvoice;
use Modules\BloodBank\Data\InvoiceCaseDetailsData;
use Modules\BloodBank\Enums\BloodBankPermission;
use Modules\BloodBank\Exceptions\BloodBankNotRunInBranch;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\Branch\Contracts\BranchModules;
use Modules\Shared\TestCatalog\Enums\TestType;
use Spatie\LaravelData\Data;

/**
 * Plugs Blood Bank into Shared billing: a bill with a Blood Bank process item (Blood Component or Blood Bank
 * Service; it may also carry other items) must carry "Care of", may only be issued in a branch that runs a blood
 * bank, and saving it opens its case from its Blood Bank lines only (charges included). A bill with only Blood Bank
 * charges, such as the additional donor charge, never reaches here.
 */
final class BloodBankInvoiceHandler implements InvoiceTestTypeHandler
{
    public function __construct(
        private readonly OpenCaseForInvoice $openCaseForInvoice,
        private readonly BranchModules $branchModules,
    ) {}

    public function testTypes(): array
    {
        return [TestType::BloodBank];
    }

    public function validateDetails(?array $details): Data
    {
        return InvoiceCaseDetailsData::validateAndCreate($details ?? []);
    }

    /**
     * @throws BloodBankNotRunInBranch rolls the bill back
     */
    public function issued(User $actor, IssuedInvoice $invoice, ?Data $details): void
    {
        if (! $details instanceof InvoiceCaseDetailsData) {
            throw new LogicException('Blood Bank bill details must come from validateDetails().');
        }

        if (! $this->branchModules->isEnabled($invoice->branchId, BloodBankPermission::MODULE)) {
            throw new BloodBankNotRunInBranch;
        }

        $this->openCaseForInvoice->handle($actor, $invoice, $details);
    }
}
