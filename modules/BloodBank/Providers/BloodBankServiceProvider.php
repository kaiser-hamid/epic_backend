<?php

namespace Modules\BloodBank\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\BloodBank\Enums\BloodBankPermission;
use Modules\BloodBank\Enums\BloodBankRoleTemplate;
use Modules\BloodBank\Models\CaseDonor;
use Modules\BloodBank\Models\Collection;
use Modules\BloodBank\Models\Crossmatch;
use Modules\BloodBank\Models\Donor;
use Modules\BloodBank\Models\PatientCase;
use Modules\BloodBank\Models\Phlebotomy;
use Modules\BloodBank\Models\Sample;
use Modules\BloodBank\Models\Unit;
use Modules\BloodBank\Services\BloodBankCancellationCheck;
use Modules\BloodBank\Services\BloodBankInvoiceHandler;
use Modules\BloodBank\Services\BloodBankTransactionalData;
use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Rbac\Services\PermissionRegistry;
use Modules\Shared\Support\Contracts\TransactionalData;

final class BloodBankServiceProvider extends ServiceProvider
{
    /**
     * A Blood Bank bill opens its case through Shared billing's test type handler; Order Cancel asks whether a case was
     * opened from the bill.
     */
    public function register(): void
    {
        $this->app->tag([BloodBankInvoiceHandler::class], InvoiceTestTypeHandler::TAG);
        $this->app->tag([BloodBankCancellationCheck::class], InvoiceCancellationCheck::TAG);
        $this->app->tag([BloodBankTransactionalData::class], TransactionalData::TAG);
    }

    public function boot(PermissionRegistry $permissions): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'blood-bank');

        Relation::morphMap([
            'bb.case' => PatientCase::class,
            'bb.donor' => Donor::class,
            'bb.case_donor' => CaseDonor::class,
            'bb.sample' => Sample::class,
            'bb.collection' => Collection::class,
            'bb.unit' => Unit::class,
            'bb.crossmatch' => Crossmatch::class,
            'bb.phlebotomy' => Phlebotomy::class,
        ]);

        $permissions->register(BloodBankPermission::class);
        $permissions->registerRoleTemplates(BloodBankRoleTemplate::class);

        Route::prefix('api')->middleware('api')->group(__DIR__.'/../Routes/api.php');
    }
}
