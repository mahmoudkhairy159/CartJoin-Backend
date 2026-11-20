<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\SettlementPayout\App\Contracts\AdyenPayoutSandboxServiceInterface;

final class AdyenSandboxPayout extends Command
{
    protected $signature = 'settlements:adyen-sandbox {payout? : ID of the approved sandbox payout} {--check : Look up an existing attempt without sending} {--preflight : Report missing sandbox configuration without making a provider request}';

    protected $description = 'Queue or check the configured EUR Adyen sandbox payout';

    public function handle(AdyenPayoutSandboxServiceInterface $sandbox): int
    {
        if ($this->option('preflight')) {
            return $this->preflight();
        }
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

    private function preflight(): int
    {
        if ($this->argument('payout') !== null || $this->option('check') || ! app()->environment(['local', 'testing'])) {
            $this->error('Run sandbox preflight by itself in the local or testing environment.');

            return self::INVALID;
        }
        $config = config('settlementpayout.adyen_sandbox');
        $required = [
            'ADYEN_PAYOUT_SANDBOX_ENABLED' => (bool) $config['enabled'],
            'ADYEN_PAYOUT_SANDBOX_TENANT_ID' => (int) $config['tenant_id'] > 0,
            'ADYEN_PAYOUT_SANDBOX_ACCOUNT_ID' => (int) $config['payout_account_id'] > 0,
            'ADYEN_PAYOUT_SANDBOX_DESTINATION_VERSION' => Str::isUuid($config['verification_version'] ?? ''),
            'ADYEN_PAYOUT_SANDBOX_BALANCE_ACCOUNT' => filled($config['source_account']),
            'ADYEN_PAYOUT_SANDBOX_TRANSFER_INSTRUMENT' => filled($config['transfer_instrument']),
            'ADYEN_PAYOUT_SANDBOX_API_KEY' => filled($config['api_key']),
            'ADYEN_PAYOUT_SANDBOX_HMAC_KEY' => ctype_xdigit($config['hmac_key'] ?? '') && strlen($config['hmac_key']) === 64,
        ];
        $missing = array_keys(array_filter($required, static fn (bool $valid): bool => ! $valid));
        if ($missing !== []) {
            $this->error('Sandbox settings missing or invalid: '.implode(', ', $missing));

            return self::FAILURE;
        }
        $this->info('Sandbox configuration is present. Provider qualification still requires a signed webhook and matching transfer lookup.');

        return self::SUCCESS;
    }
}
