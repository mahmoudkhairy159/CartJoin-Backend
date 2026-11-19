<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Console;

use Illuminate\Console\Command;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;

final class ReconcileMerchantStatements extends Command
{
    protected $signature = 'settlements:reconcile-merchant-statements';

    protected $description = 'Queue pending recorded statement verification without moving money.';

    public function handle(MerchantStatementReconciliationInterface $service): int
    {
        $this->info('Queued '.$service->queuePending().' recorded statement verification jobs.');

        return self::SUCCESS;
    }
}
