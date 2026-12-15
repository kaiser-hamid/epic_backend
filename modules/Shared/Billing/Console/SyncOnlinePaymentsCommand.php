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

    protected $description = 'Ask the payment relay for payments LIS has not confirmed (none are recorded yet)';

    public function handle(SyncOnlinePayments $syncOnlinePayments): int
    {
        $result = $syncOnlinePayments->handle();

        $this->info("Received {$result['received']} payments, left unconfirmed.");

        return self::SUCCESS;
    }
}
