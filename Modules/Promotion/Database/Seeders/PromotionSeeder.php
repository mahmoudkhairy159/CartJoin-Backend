<?php

declare(strict_types=1);

namespace Modules\Promotion\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Models\PromotionReward;
use Modules\Promotion\App\Models\PromotionRule;
use Modules\Tenant\App\Models\Tenant;

/**
 * Active cart promotions: 10% off over 1000 EGP (Ramadan-style Egypt promo).
 */
class PromotionSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('PromotionSeeder: no tenants.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $promotion = Promotion::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('name', 'Egypt Free Shipping Boost 10%')
                ->first();

            if ($promotion === null) {
                $promotion = new Promotion;
                $promotion->tenant_id = $tenant->id;
                $promotion->name = 'Egypt Free Shipping Boost 10%';
                $created++;
            }

            $promotion->type = 'percentage_discount';
            $promotion->status = PromotionStatus::ACTIVE;
            $promotion->starts_at = $this->seedNow()->subDays(7);
            $promotion->ends_at = $this->seedNow()->addMonths(2);
            $promotion->priority = 10;
            $promotion->is_stackable = false;
            $promotion->save();

            PromotionRule::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'promotion_id' => $promotion->id,
                    'condition_type' => 'cart_total_above',
                ],
                [
                    'payload_json' => ['amount' => '1000.00', 'currency' => 'EGP'],
                ]
            );

            PromotionReward::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'promotion_id' => $promotion->id,
                    'reward_type' => 'percentage_off',
                ],
                [
                    'payload_json' => ['percent' => 10],
                ]
            );
        }

        $this->seedStatistics('PromotionSeeder', [
            'Promotions created' => $created,
            'Promotions in DB' => Promotion::withoutGlobalScopes()->count(),
        ]);
    }
}
