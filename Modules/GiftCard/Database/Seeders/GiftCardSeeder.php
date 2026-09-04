<?php

declare(strict_types=1);

namespace Modules\GiftCard\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\Tenant\App\Models\Tenant;

/**
 * Gift card policies only (EGP denominations). No plaintext card codes.
 */
class GiftCardSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('GiftCardSeeder: no tenants.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            foreach (
                [
                    GiftCardType::PURCHASED,
                    GiftCardType::COMPENSATORY,
                ] as $type
            ) {
                $policy = GiftCardPolicy::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'card_type' => $type->value,
                    ],
                    [
                        'denominations' => ['100.00', '250.00', '500.00', '1000.00'],
                        'minimum_amount' => '50.00',
                        'maximum_amount' => '5000.00',
                        'expiry_days' => 365,
                        'purchase_refundable' => 0,
                        'stacking_enabled' => 1,
                        'maximum_cards_per_order' => 3,
                        'reservation_ttl_minutes' => 30,
                        'notify_on_issue' => 1,
                        'notify_on_redemption' => 1,
                        'notify_before_expiry' => 1,
                        'status' => GiftCardPolicyStatus::ACTIVE->value,
                    ]
                );

                if ($policy->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->seedStatistics('GiftCardSeeder', [
            'Policies created' => $created,
            'Policies in DB' => GiftCardPolicy::withoutGlobalScopes()->count(),
        ]);
    }
}
