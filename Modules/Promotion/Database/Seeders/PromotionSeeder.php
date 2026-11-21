<?php

declare(strict_types=1);

namespace Modules\Promotion\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Product\App\Models\Product;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Models\PromotionReward;
use Modules\Promotion\App\Models\PromotionRule;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds a realistic promotion calendar per tenant: one live promotion, one
 * scheduled, one draft, one ended and one cancelled.
 *
 * Pricing applies promotions per product line and only uses the single
 * highest-priority promotion live at that moment, so:
 * - every promotion that can go live targets products (a `product` rule), never
 *   a cart total, which line pricing cannot evaluate;
 * - live and scheduled windows never overlap, so each one really discounts
 *   during its own dates;
 * - targeted products are outside the live flash sales, so the two never stack.
 *
 * Idempotent by (tenant_id, name); the earlier demo promotion is found by its
 * legacy name. Rules and rewards are owned by this seeder and rewritten on every
 * run; redemptions are left untouched.
 */
class PromotionSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    /** Names BannerSeeder uses to find the campaign behind a banner. */
    public const WINTER_COMFORT = 'Winter Comfort 15%';

    public const BACK_TO_SCHOOL = 'Back to School Bookcases 12%';

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('PromotionSeeder: no tenants.');

            return;
        }

        $created = 0;
        $updated = 0;
        $untargeted = 0;

        foreach ($tenants as $tenant) {
            $tenantId = (int) $tenant->id;

            foreach ($this->promotionDefinitions() as $definition) {
                $promotion = $this->existingPromotion($tenantId, [$definition['name'], ...$definition['legacy_names']]);

                if ($promotion === null) {
                    $promotion = new Promotion;
                    $promotion->tenant_id = $tenantId;
                    $created++;
                } else {
                    $updated++;
                }

                $promotion->name = $definition['name'];
                $promotion->type = $definition['type'];
                $promotion->status = $definition['status'];
                $promotion->starts_at = $this->seedNow()->addDays($definition['starts_offset_days']);
                $promotion->ends_at = $this->seedNow()->addDays($definition['ends_offset_days']);
                $promotion->priority = $definition['priority'];
                $promotion->is_stackable = false;
                $promotion->save();

                PromotionRule::withoutGlobalScopes()->where('promotion_id', $promotion->id)->delete();
                PromotionReward::withoutGlobalScopes()->where('promotion_id', $promotion->id)->delete();

                [$conditionType, $payload] = $this->rulePayload($tenantId, $definition['rule']);
                if ($payload === null) {
                    $untargeted++;
                } else {
                    PromotionRule::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'promotion_id' => $promotion->id,
                        'condition_type' => $conditionType,
                        'payload_json' => $payload,
                    ]);
                }

                PromotionReward::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'promotion_id' => $promotion->id,
                    'reward_type' => $definition['reward'][0],
                    'payload_json' => $definition['reward'][1],
                ]);
            }
        }

        $this->seedStatistics('PromotionSeeder', [
            'Promotions created' => $created,
            'Promotions updated' => $updated,
            'Promotions missing their target products' => $untargeted,
            'Promotions in DB' => Promotion::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @param  list<string>  $names
     */
    private function existingPromotion(int $tenantId, array $names): ?Promotion
    {
        foreach ($names as $name) {
            $promotion = Promotion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('name', $name)
                ->first();

            if ($promotion !== null) {
                return $promotion;
            }
        }

        return null;
    }

    /**
     * @param  array{0: string, 1: array<int|string, string>}  $rule
     * @return array{0: string, 1: array<string, mixed>|null}
     */
    private function rulePayload(int $tenantId, array $rule): array
    {
        [$conditionType, $target] = $rule;

        if ($conditionType !== 'product') {
            return [$conditionType, $target];
        }

        $ids = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('slug', $target)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        // A product rule with no products would make the promotion apply to nothing.
        return [$conditionType, $ids === [] ? null : ['product_ids' => $ids]];
    }

    /**
     * Prices for reference: inner trousers 270 EGP, slippers 370 EGP, fridge
     * 24,549 EGP, bed 7,231 EGP, bookcase 7,819 EGP, display niche 5,236 EGP.
     *
     * @return list<array{
     *     name: string,
     *     legacy_names: list<string>,
     *     type: string,
     *     status: PromotionStatus,
     *     starts_offset_days: int,
     *     ends_offset_days: int,
     *     priority: int,
     *     rule: array{0: string, 1: array<int|string, string>},
     *     reward: array{0: string, 1: array<string, string>}
     * }>
     */
    private function promotionDefinitions(): array
    {
        return [
            // Live now; advertised by the "Winter Comfort" home banner and the
            // slippers product-page banner.
            [
                'name' => self::WINTER_COMFORT,
                'legacy_names' => ['Egypt Free Shipping Boost 10%'],
                'type' => 'percentage_discount',
                'status' => PromotionStatus::ACTIVE,
                'starts_offset_days' => -3,
                'ends_offset_days' => 9,
                'priority' => 20,
                'rule' => ['product', [
                    'womens-eva-medical-slippers-comfort-originals',
                    'winter-womens-inner-trousers-omr-cotton',
                ]],
                'reward' => ['percentage', ['value' => '15']],
            ],
            // Scheduled: starts the day after Winter Comfort ends.
            [
                'name' => 'Fridge Week 8%',
                'legacy_names' => [],
                'type' => 'percentage_discount',
                'status' => PromotionStatus::ACTIVE,
                'starts_offset_days' => 10,
                'ends_offset_days' => 17,
                'priority' => 20,
                'rule' => ['product', ['fresh-no-frost-fridge-426l-fnt-ms540liwg']],
                'reward' => ['percentage', ['value' => '8']],
            ],
            // Draft the merchant has not published yet.
            [
                'name' => '500 EGP Off the Upholstered Bed',
                'legacy_names' => [],
                'type' => 'fixed_discount',
                'status' => PromotionStatus::DRAFT,
                'starts_offset_days' => 21,
                'ends_offset_days' => 35,
                'priority' => 10,
                'rule' => ['product', ['upholstered-bed-gray-200x100']],
                'reward' => ['fixed', ['amount' => '500.00', 'currency' => 'EGP']],
            ],
            // Ended; the "Back to School" banner ran on these dates.
            [
                'name' => self::BACK_TO_SCHOOL,
                'legacy_names' => [],
                'type' => 'percentage_discount',
                'status' => PromotionStatus::ENDED,
                'starts_offset_days' => -60,
                'ends_offset_days' => -46,
                'priority' => 10,
                'rule' => ['product', [
                    'grad-bookcase-white-100x140x30',
                    'display-niche-white-5-shelves-30x141x30',
                ]],
                'reward' => ['percentage', ['value' => '12']],
            ],
            // Cancelled before launch: free shipping over a cart total is a
            // checkout-level offer that line pricing cannot apply.
            [
                'name' => 'Free Shipping Over 1,500 EGP',
                'legacy_names' => [],
                'type' => 'free_shipping',
                'status' => PromotionStatus::CANCELLED,
                'starts_offset_days' => -6,
                'ends_offset_days' => -4,
                'priority' => 5,
                'rule' => ['cart_total_above', ['threshold' => '1500.00', 'currency' => 'EGP']],
                'reward' => ['free_shipping', []],
            ],
        ];
    }
}
