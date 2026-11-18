<?php

declare(strict_types=1);

namespace Modules\Payment\Database\Seeders;

use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;

/** Seeds selectable gateways before checkout/payment initiation. */
class PaymentGatewaySeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $providers = [
            PaymentGatewayProvider::COD->value => ['label' => 'Cash on Delivery', 'sort_order' => 1],
            PaymentGatewayProvider::BANK_TRANSFER->value => ['label' => 'Bank Transfer', 'sort_order' => 2],
            PaymentGatewayProvider::PAYMOB->value => ['label' => 'Paymob Card', 'sort_order' => 3],
        ];
        $created = 0;
        $now = $this->seedNow();

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach ($providers as $provider => $definition) {
                $gateway = PaymentGateway::withoutGlobalScopes()->firstOrNew([
                    'tenant_id' => $tenantId,
                    'provider' => PaymentGatewayProviderCode::fromWire($provider),
                ]);

                if ($gateway->exists) {
                    continue;
                }

                $gateway->timestamps = false;
                $gateway->forceFill([
                    'label' => $definition['label'],
                    'is_active' => 1,
                    'config' => $provider === PaymentGatewayProvider::PAYMOB->value
                        ? ['api_key' => 'seed-api-key', 'integration_id' => 'seed-integration', 'hmac_secret' => 'seed-hmac']
                        : null,
                    'sort_order' => $definition['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->saveQuietly();
                $gateway->timestamps = true;
                $created++;
            }
        }

        $this->seedStatistics('PaymentGatewaySeeder', [
            'Gateways created' => $created,
            'Gateways in database' => PaymentGateway::withoutGlobalScopes()->count(),
        ]);
    }
}
