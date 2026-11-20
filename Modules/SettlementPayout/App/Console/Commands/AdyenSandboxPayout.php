<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Console\Commands;

use Illuminate\Console\Command;
use Modules\SettlementPayout\App\Contracts\AdyenPayoutSandboxServiceInterface;

final class AdyenSandboxPayout extends Command
{
    protected $signature = 'settlements:adyen-sandbox {payout : ID of the approved sandbox payout} {--check : Look up an existing attempt without sending}';

    protected $description = 'Queue or check the configured EUR Adyen sandbox payout';

    public function handle(AdyenPayoutSandboxServiceInterface $sandbox): int
    {
        $id = filter_var($this->argument('payout'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->error('Enter a positive payout ID.');

            return self::INVALID;
        }
        $tenantId = (int) config('settlementpayout.adyen_sandbox.tenant_id');
        $attempt = $this->option('check') ? $sandbox->check($tenantId, $id) : $sandbox->request($tenantId, $id);
        $this->info(sprintf('Sandbox attempt %d (%s).', $attempt->id, strtolower($attempt->status->name)));

        return self::SUCCESS;
    }
}
