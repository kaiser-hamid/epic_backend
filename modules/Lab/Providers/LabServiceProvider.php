<?php

namespace Modules\Lab\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Lab\Enums\LabPermission;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabReport;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Lab\Services\LabCancellationCheck;
use Modules\Lab\Services\LabInvoiceHandler;
use Modules\Lab\Services\LabTransactionalData;
use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\Billing\Contracts\InvoiceLinesChangeHandler;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Rbac\Services\PermissionRegistry;
use Modules\Shared\Support\Contracts\TransactionalData;

final class LabServiceProvider extends ServiceProvider
{
    /**
     * A Lab bill opens its lab order through Shared billing's test type handler, which also follows Exam Add and
     * Exam / Order Cancel; those cancels ask which exams' tubes were collected.
     */
    public function register(): void
    {
        $this->app->tag([LabInvoiceHandler::class], InvoiceTestTypeHandler::TAG);
        $this->app->tag([LabInvoiceHandler::class], InvoiceLinesChangeHandler::LINES_CHANGE_TAG);
        $this->app->tag([LabCancellationCheck::class], InvoiceCancellationCheck::TAG);
        $this->app->tag([LabTransactionalData::class], TransactionalData::TAG);
    }

    public function boot(PermissionRegistry $permissions): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Relation::morphMap([
            'lab.order' => LabOrder::class,
            'lab.sample' => LabSample::class,
            'lab.report' => LabReport::class,
            'lab.test' => LabTest::class,
        ]);

        $permissions->register(LabPermission::class);

        RateLimiter::for('lab-sample-write', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->user()?->getAuthIdentifier()));

        Route::prefix('api')->middleware('api')->group(__DIR__.'/../Routes/api.php');
    }
}
