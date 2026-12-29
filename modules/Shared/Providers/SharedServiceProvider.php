<?php

namespace Modules\Shared\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Routing\Router;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Services\EloquentAuditLogger;
use Modules\Shared\Auth\Console\SuperAdminCommand;
use Modules\Shared\Auth\Http\Middleware\EnsureBranchSession;
use Modules\Shared\Auth\Http\Middleware\EnsurePasswordIsChanged;
use Modules\Shared\Auth\Http\Middleware\EnsureSuperAdmin;
use Modules\Shared\Auth\Http\Middleware\EnsureUserIsActive;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Auth\Policies\UserPolicy;
use Modules\Shared\Auth\Services\BranchAwareDatabaseSessionHandler;
use Modules\Shared\Billing\Console\SyncOnlinePaymentsCommand;
use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\Billing\Contracts\InvoiceDirectory;
use Modules\Shared\Billing\Contracts\InvoiceLinesChangeHandler;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Events\InvoiceIssued;
use Modules\Shared\Billing\Listeners\TextInvoiceConfirmationToPatient;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;
use Modules\Shared\Billing\Services\EloquentInvoiceDirectory;
use Modules\Shared\Billing\Services\EprsPaymentGateway;
use Modules\Shared\Billing\Services\EprsRequestSigner;
use Modules\Shared\Billing\Services\InvoiceCancellationGate;
use Modules\Shared\Billing\Services\InvoiceItemAdditionPricer;
use Modules\Shared\Billing\Services\InvoiceLinesChangeNotifier;
use Modules\Shared\Billing\Services\InvoiceWriter;
use Modules\Shared\Branch\Contracts\BranchModules;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Branch\Services\DatabaseBranchModules;
use Modules\Shared\Branch\Services\SessionCurrentBranch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Files\Contracts\FileStore;
use Modules\Shared\Files\Services\DiskFileStore;
use Modules\Shared\Notification\Contracts\ErrorAlertSender;
use Modules\Shared\Notification\Contracts\SmsOutbox;
use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Services\ErrorAlertHandler;
use Modules\Shared\Notification\Services\LogSmsSender;
use Modules\Shared\Notification\Services\QueuedSmsOutbox;
use Modules\Shared\Notification\Services\SlackErrorAlertSender;
use Modules\Shared\Notification\Services\SmsNetBdSmsSender;
use Modules\Shared\Numbering\Contracts\NumberGenerator;
use Modules\Shared\Numbering\Services\DatabaseNumberGenerator;
use Modules\Shared\Patient\Contracts\PatientDirectory;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Patient\Services\EloquentPatientDirectory;
use Modules\Shared\Printing\Contracts\LabelRenderer;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Printing\Models\BarcodeLabel;
use Modules\Shared\Printing\Services\EloquentPrintLogger;
use Modules\Shared\Printing\Services\EzplLabelRenderer;
use Modules\Shared\Printing\Services\MpdfRenderer;
use Modules\Shared\Rbac\Console\SyncPermissionsCommand;
use Modules\Shared\Rbac\Contracts\AccessChecker;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\Rbac\Enums\SharedRoleTemplate;
use Modules\Shared\Rbac\Models\Role;
use Modules\Shared\Rbac\Services\BranchAccessChecker;
use Modules\Shared\Rbac\Services\PermissionRegistry;
use Modules\Shared\Support\Actions\ResetTransactionalData;
use Modules\Shared\Support\Console\ResetTransactionalDataCommand;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Contracts\TransactionalData;
use Modules\Shared\Support\Listeners\CheckInfrastructure;
use Modules\Shared\Support\Services\CacheIdempotencyGuard;
use Modules\Shared\Support\Services\CacheRecordLock;
use Modules\Shared\Support\Services\SharedTransactionalData;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class SharedServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        PrintLogger::class => EloquentPrintLogger::class,
        PdfRenderer::class => MpdfRenderer::class,
        LabelRenderer::class => EzplLabelRenderer::class,
        AuditLogger::class => EloquentAuditLogger::class,
        NumberGenerator::class => DatabaseNumberGenerator::class,
        InvoiceDirectory::class => EloquentInvoiceDirectory::class,
        PaymentGateway::class => EprsPaymentGateway::class,
        PatientDirectory::class => EloquentPatientDirectory::class,
        RecordLock::class => CacheRecordLock::class,
        SmsOutbox::class => QueuedSmsOutbox::class,
        ErrorAlertSender::class => SlackErrorAlertSender::class,
        IdempotencyGuard::class => CacheIdempotencyGuard::class,
        FileStore::class => DiskFileStore::class,
    ];

    /**
     * @var array<class-string, class-string>
     */
    public array $singletons = [
        PermissionRegistry::class => PermissionRegistry::class,
    ];

    /**
     * The SMS providers `services.sms.driver` picks from. A new provider: a class implementing `SmsSender`, its
     * config under `services.sms`, and an entry here.
     *
     * @var array<string, class-string<SmsSender>>
     */
    private const array SMS_DRIVERS = [
        'log' => LogSmsSender::class,
        'sms_net_bd' => SmsNetBdSmsSender::class,
    ];

    /**
     * Services that remember what they read for the rest of one request (the session's branch, its modules, a
     * user's grants). Never cached across requests.
     *
     * @var array<class-string, class-string>
     */
    private const array PER_REQUEST = [
        CurrentBranch::class => SessionCurrentBranch::class,
        BranchModules::class => DatabaseBranchModules::class,
        AccessChecker::class => BranchAccessChecker::class,
    ];

    /**
     * Modules that open their own record from a bill of their test type tag an `InvoiceTestTypeHandler`, and an
     * `InvoiceCancellationCheck` that says whether the bill may still be cancelled.
     */
    public function register(): void
    {
        foreach (self::PER_REQUEST as $abstract => $concrete) {
            $this->app->scoped($abstract, $concrete);
        }

        // A new request starts with empty memos, also when one app serves several requests (tests, Octane).
        // Queue workers already reset scoped services before each job.
        $this->app->rebinding('request', function (Application $app): void {
            foreach (array_keys(self::PER_REQUEST) as $abstract) {
                $app->forgetInstance($abstract);
            }
        });

        $this->app->when([InvoiceWriter::class, InvoiceItemAdditionPricer::class])
            ->needs('$testTypeHandlers')
            ->giveTagged(InvoiceTestTypeHandler::TAG);

        $this->app->when(InvoiceCancellationGate::class)
            ->needs('$checks')
            ->giveTagged(InvoiceCancellationCheck::TAG);

        $this->app->when(InvoiceLinesChangeNotifier::class)
            ->needs('$handlers')
            ->giveTagged(InvoiceLinesChangeHandler::LINES_CHANGE_TAG);

        $this->app->when(EprsPaymentGateway::class)->needs('$baseUrl')->giveConfig('services.eprs.base_url');
        $this->app->when(EprsPaymentGateway::class)->needs('$timeout')->giveConfig('services.eprs.timeout');
        $this->app->when(EprsRequestSigner::class)->needs('$secret')->giveConfig('services.eprs.shared_secret');

        $this->registerSmsSender();
        $this->registerErrorAlerts();

        $this->app->scoped(UserPolicy::class);

        $this->app->tag([SharedTransactionalData::class], TransactionalData::TAG);
        $this->app->when(ResetTransactionalData::class)
            ->needs('$sources')
            ->giveTagged(TransactionalData::TAG);
    }

    public function boot(PermissionRegistry $permissions, Router $router): void
    {
        $this->loadMigrationsFrom([
            __DIR__.'/../Doctor/Database/Migrations',
            __DIR__.'/../TestCatalog/Database/Migrations',
            __DIR__.'/../Patient/Database/Migrations',
            __DIR__.'/../Billing/Database/Migrations',
            __DIR__.'/../Printing/Database/Migrations',
            __DIR__.'/../Branch/Database/Migrations',
            __DIR__.'/../Auth/Database/Migrations',
            __DIR__.'/../Rbac/Database/Migrations',
            __DIR__.'/../Audit/Database/Migrations',
            __DIR__.'/../Numbering/Database/Migrations',
            __DIR__.'/../Notification/Database/Migrations',
            __DIR__.'/../Files/Database/Migrations',
        ]);

        $this->loadViewsFrom(__DIR__.'/../Billing/Resources/views', 'billing');

        Relation::morphMap([
            'sh.user' => User::class,
            'sh.branch' => Branch::class,
            'sh.role' => Role::class,
            'sh.patient' => PatientMaster::class,
            'sh.billing' => Billing::class,
            'sh.billing_payment' => BillingPayment::class,
            'sh.billing_change' => BillingChange::class,
            'sh.doctor' => Doctor::class,
            'sh.corporate' => Corporate::class,
            'sh.lab' => Lab::class,
            'sh.vendor' => Vendor::class,
            'sh.sister_concern' => SisterConcern::class,
            'sh.director_shareholder' => DirectorShareholder::class,
            'sh.special_doctor_ward' => SpecialDoctorWard::class,
            'sh.discount_policy' => DiscountPolicy::class,
            'sh.barcode_label' => BarcodeLabel::class,
        ]);

        $permissions->register(SharedPermission::class);
        $permissions->registerRoleTemplates(SharedRoleTemplate::class);

        Event::listen(InvoiceIssued::class, TextInvoiceConfirmationToPatient::class);
        Event::listen(DiagnosingHealth::class, CheckInfrastructure::class);

        $this->bootAuthorization();
        $this->bootAuthentication($router);
        $this->bootBillingRateLimits();
        $this->bootPagination();
        $this->bootDiscountReferenceBindings();
        $this->bootTestCatalogBindings();

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPermissionsCommand::class, SuperAdminCommand::class, ResetTransactionalDataCommand::class, SyncOnlinePaymentsCommand::class]);
        }
    }

    /**
     * `SmsSender` is the provider `services.sms.driver` names, resolved on use so a config change takes effect
     * without touching code. An unknown driver fails loudly instead of quietly not sending.
     */
    private function registerSmsSender(): void
    {
        $this->app->bind(SmsSender::class, function (Application $app): SmsSender {
            $driver = (string) $app->make('config')->get('services.sms.driver');

            return $app->make(self::SMS_DRIVERS[$driver] ?? throw new InvalidArgumentException(
                "Unknown SMS driver [{$driver}]. Set SMS_DRIVER to one of: ".implode(', ', array_keys(self::SMS_DRIVERS)).'.',
            ));
        });

        $netBd = SmsNetBdSmsSender::class;
        $this->app->when($netBd)->needs('$baseUrl')->giveConfig('services.sms.sms_net_bd.base_url');
        $this->app->when($netBd)->needs('$apiKey')->giveConfig('services.sms.sms_net_bd.api_key');
        $this->app->when($netBd)->needs('$senderId')->giveConfig('services.sms.sms_net_bd.sender_id');
        $this->app->when($netBd)->needs('$timeout')->giveConfig('services.sms.sms_net_bd.timeout');
    }

    /**
     * The Slack bot and channel that the `slack_alerts` log channel posts errors to (`services.slack.alerts`).
     */
    private function registerErrorAlerts(): void
    {
        $slack = SlackErrorAlertSender::class;
        $this->app->when($slack)->needs('$token')->giveConfig('services.slack.alerts.bot_token');
        $this->app->when($slack)->needs('$channel')->giveConfig('services.slack.alerts.channel');
        $this->app->when($slack)->needs('$timeout')->giveConfig('services.slack.alerts.timeout');

        $this->app->when(ErrorAlertHandler::class)->needs('$appName')->giveConfig('app.name');
        $this->app->when(ErrorAlertHandler::class)->needs('$dedupeMinutes')->giveConfig('services.slack.alerts.dedupe_minutes');
    }

    /**
     * Paginated collections answer with the server-side pagination state of the shadcn/ui data table
     * (TanStack Table): a zero-based `page_index`, `page_size`, `page_count` and `row_count`. The request
     * side stays Laravel's one-based `page` plus `per_page`.
     */
    private function bootPagination(): void
    {
        ResourceCollection::macro('paginationInformation', function (Request $request, array $paginated, array $default): array {
            return [
                'meta' => [
                    'page_index' => $paginated['current_page'] - 1,
                    'page_size' => $paginated['per_page'],
                    'page_count' => $paginated['last_page'],
                    'row_count' => $paginated['total'],
                ],
            ];
        });
    }

    /**
     * Config > Marketing routes: `{discountReferenceList}` is the list from its slug (`DiscountReferenceType::slug()`),
     * `{discountReference}` an entry of that list by id, with whether a bill names it. An unknown list or entry, or a
     * deleted one, is a 404. Marketing > Corporate Checkups: `{checkupCompany}` is a corporate engaged for the
     * pre-health checkup, else a 404.
     */
    private function bootDiscountReferenceBindings(): void
    {
        Route::bind('discountReferenceList', fn (string $slug): DiscountReferenceType => DiscountReferenceType::fromSlug($slug)
            ?? throw new NotFoundHttpException);

        Route::bind('checkupCompany', fn (string $id): Corporate => Corporate::query()->offeringCheckup()->whereKey((int) $id)->firstOrFail());

        Route::bind('discountReference', function (string $id, RouteDefinition $route): Model {
            $list = DiscountReferenceType::fromSlug((string) $route->originalParameter('discountReferenceList'))
                ?? throw new NotFoundHttpException;

            return $list->listModelClass()::query()->withExists('discountedBills')->whereKey((int) $id)->firstOrFail();
        });
    }

    /**
     * Diagnostic System > Configuration routes: `{urgentDeliveryItem}` is a test item of the `urgent_delivery` kind and
     * `{consumable}` one of the `consumable` kind; any other item, or a deleted one, is a 404.
     */
    private function bootTestCatalogBindings(): void
    {
        Route::bind('urgentDeliveryItem', fn (string $id): TestItem => TestItem::query()
            ->where('kind', TestItemKind::UrgentDelivery)
            ->whereKey((int) $id)
            ->firstOrFail());

        Route::bind('consumable', fn (string $id): TestItem => TestItem::query()
            ->where('kind', TestItemKind::Consumable)
            ->whereKey((int) $id)
            ->firstOrFail());
    }

    /**
     * Any ability that is a catalog permission (e.g. `can:bb.unit.issue`) is answered by the branch-scoped
     * AccessChecker; other abilities fall through to Policies as usual.
     */
    private function bootAuthorization(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if (! $this->app->make(PermissionRegistry::class)->has($ability)) {
                return null;
            }

            return $this->app->make(AccessChecker::class)->allows($user, $ability);
        });
    }

    /**
     * Each billing action has its own bucket. The quote runs on every bill form change.
     */
    private function bootBillingRateLimits(): void
    {
        RateLimiter::for('billing-create', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-quote', fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-cancel', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-item-add', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-item-cancel', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-discount', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-update', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-due-collect', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('billing-refund', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('discount-policy-write', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('corporate-checkup-write', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('corporate-employee-import', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('health-package-write', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('barcode-label-write', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('catalog-write', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->user()?->getAuthIdentifier()));
    }

    private function bootAuthentication(Router $router): void
    {
        $this->app->make(SessionManager::class)->extend('database', function ($app): BranchAwareDatabaseSessionHandler {
            return new BranchAwareDatabaseSessionHandler(
                $app['db']->connection($app['config']['session.connection']),
                $app['config']['session.table'],
                $app['config']['session.lifetime'],
                $app,
            );
        });

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by(Str::lower($request->string('username')->toString()).'|'.$request->ip()),
            Limit::perMinute(20)->by('login-ip|'.$request->ip()),
        ]);

        RateLimiter::for('login-branches', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('password', fn (Request $request): Limit => Limit::perMinute(6)->by((string) $request->user()?->getAuthIdentifier()));

        $router->aliasMiddleware('erp.active', EnsureUserIsActive::class);
        $router->aliasMiddleware('erp.branch', EnsureBranchSession::class);
        $router->aliasMiddleware('erp.password-changed', EnsurePasswordIsChanged::class);
        $router->aliasMiddleware('erp.super-admin', EnsureSuperAdmin::class);
        $router->middlewareGroup('erp.auth', ['auth:sanctum', 'erp.active', 'erp.branch']);

        Route::prefix('api')->middleware('api')->group(__DIR__.'/../Routes/api.php');
    }
}
