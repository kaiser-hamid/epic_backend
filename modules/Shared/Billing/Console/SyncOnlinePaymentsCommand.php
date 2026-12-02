<?php

namespace Modules\Shared\Billing\Console;

use Illuminate\Console\Command;
use Modules\Shared\Billing\Actions\SyncOnlinePayments;

/**
 * Scheduled every minute (`routes/console.php`).
 */
final class SyncOnlinePaymentsCommand extends Command
{
    protected $signature = 'billing:sync-online-payments';

    protected $description = 'Record the payments the payment relay has not had confirmed, then confirm them';

    public function handle(SyncOnlinePayments $syncOnlinePayments): int
    {
        $result = $syncOnlinePayments->handle();

        $this->info("Received {$result['received']} payments, updated {$result['updated']} bills.");

        return self::SUCCESS;
    }
}
