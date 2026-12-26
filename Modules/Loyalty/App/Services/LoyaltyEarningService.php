<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyEarningInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\DTOs\AwardedItemResult;
use Modules\Loyalty\App\DTOs\AwardResult;
use Modules\Loyalty\App\DTOs\DeliveredOrderData;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyTier;
use Modules\Loyalty\App\Support\Money;

/**
 * Versioned qualifying-spend earning with rational ratio, floor rounding,
 * exclusions, first-order bonus, and per-item idempotent allocation.
 */
final class LoyaltyEarningService implements LoyaltyEarningInterface
{
    public function __construct(
        private readonly LoyaltyOperationsRepositoryInterface $operations,

        private LoyaltyProgramRepositoryInterface $programs,
        private LoyaltyLedgerRepositoryInterface $ledger,
        private LoyaltyAccountService $accounts,
        private LoyaltyLedgerService $ledgerService,
        private LoyaltyTierEvaluationService $tiers,
    ) {}

    public function awardDeliveredItems(DeliveredOrderData $data): AwardResult
    {
        $program = $this->programs->findActiveForTenant($data->tenantId)
            ?? throw new LoyaltyIneligibleException('Loyalty is not available for this tenant.');
        if ($program->status !== LoyaltyProgramStatus::ACTIVE) {
            throw new LoyaltyIneligibleException('The loyalty program is not active.');
        }

        if ($program->currency_id !== null && (int) $program->currency_id !== $data->currencyId) {
            throw LoyaltyIneligibleException::for('wrong_currency');
        }
        $qualifiedAt = $data->qualifiedAt === null ? null : Carbon::parse($data->qualifiedAt)->utc();
        $version = $this->resolveActiveVersion($data->tenantId, $program->id, $qualifiedAt);

        $evaluateAccountId = null;
        $result = DB::transaction(function () use ($data, $version, $qualifiedAt, &$evaluateAccountId): AwardResult {
            $account = $this->accounts->ensureAccount($data->tenantId, $data->userId);
            $account = $account->newQuery()->where('tenant_id', $data->tenantId)->lockForUpdate()->findOrFail($account->id);
            if ($account->status !== LoyaltyAccountStatus::ACTIVE) {
                throw LoyaltyIneligibleException::for('account_suspended');
            }
            // The tier held at the successful qualification decision determines the earn multiplier; it
            // is snapshotted per award so the credit stays reproducible.
            $tierId = $qualifiedAt === null ? $account->tier_id : $this->operations->tierHistoryQueryForTenant($data->tenantId)
                ->where('loyalty_account_id', $account->id)->where('effective_from', '<=', $qualifiedAt)
                ->latest('effective_from')->latest('id')->value('new_tier_id');
            $tier = $this->resolveTier($data->tenantId, $tierId === null ? null : (int) $tierId);
            $orderLimit = (int) ($version->per_order_points_limit ?? PHP_INT_MAX);
            $dailyLimit = (int) ($version->daily_earn_limit_per_account ?? $version->daily_account_points_limit ?? PHP_INT_MAX);
            if ($dailyLimit !== PHP_INT_MAX) {
                $day = now($version->tenant_timezone ?? 'UTC')->startOfDay();
                $dailyLimit -= (int) $this->ledger->transactionQueryForTenant($data->tenantId)
                    ->where('loyalty_account_id', $account->id)->where('effective_at', '>=', $day->copy()->utc())
                    ->whereIn('type', [LoyaltyTransactionType::PURCHASE_EARN->value, LoyaltyTransactionType::FIRST_ORDER_BONUS->value])->sum('points');
            }
            $isFirstQualifyingOrder = ! $this->ledger->transactionQueryForTenant($data->tenantId)
                ->where('loyalty_account_id', $account->id)
                ->whereIn('type', [LoyaltyTransactionType::PURCHASE_EARN->value, LoyaltyTransactionType::FIRST_ORDER_BONUS->value])
                ->exists();

            $awardedItems = [];
            $totalAwarded = 0;
            $primaryTransactionId = null;
            $primaryLotId = null;
            $wasReplay = false;
            $hasQualifyingItem = false;

            foreach ($data->items as $item) {
                $sourceKey = $this->itemSourceKey($data->orderId, $item->orderItemId);
                $existing = $this->ledger->findTransactionBySourceEventKey($data->tenantId, $sourceKey);
                if ($existing !== null) {
                    $awardedItems[] = new AwardedItemResult($item->orderItemId, 0, $existing->id, eligible: true, reason: 'replay');
                    $wasReplay = true;
                    $hasQualifyingItem = true;

                    continue;
                }

                if ($this->isExcluded($version, $item)) {
                    $awardedItems[] = new AwardedItemResult($item->orderItemId, 0, null, eligible: false, reason: 'excluded');

                    continue;
                }

                $qualifyingSpend = $this->qualifyingSpend($version, $item);
                $hasQualifyingItem = $hasQualifyingItem || bccomp($qualifyingSpend, '0.00', 2) > 0;
                $basePoints = $this->calculatePoints($version, $qualifyingSpend);
                $points = max(0, min($this->applyTierMultiplier($basePoints, $tier), $orderLimit - $totalAwarded, $dailyLimit - $totalAwarded));
                if ($points <= 0 && bccomp($qualifyingSpend, '0.00', 2) <= 0) {
                    $awardedItems[] = new AwardedItemResult($item->orderItemId, 0, null, eligible: false, reason: 'zero_points');

                    continue;
                }

                $expiresAt = $version->expiry_days !== null ? now()->addDays($version->expiry_days) : null;
                $transaction = $this->ledgerService->post(
                    tenantId: $data->tenantId,
                    accountId: $account->id,
                    type: LoyaltyTransactionType::PURCHASE_EARN,
                    signedPoints: $points,
                    idempotencyKey: 'earn:'.$sourceKey,
                    sourceEventKey: $sourceKey,
                    programVersionId: $version->id,
                    context: [
                        'reference_type' => 'order_item',
                        'reference_id' => $item->orderItemId,
                        'expires_at' => $expiresAt,
                        'calculation_snapshot' => [
                            'qualifying_spend' => $qualifyingSpend,
                            'qualifying_spend_minor' => Money::toMinor($qualifyingSpend),
                            'paid_basis_minor' => Money::toMinor($item->paidLineTotal ?? bcsub($item->lineTotal, $item->loyaltyDiscountAmount, 2)),
                            'paid_basis_excludes_loyalty' => true,
                            'loyalty_funded_minor' => Money::toMinor($item->loyaltyDiscountAmount),
                            'original_quantity' => $item->quantity,
                            'original_line_total_minor' => Money::toMinor($item->lineTotal),
                            'numerator' => $version->earn_numerator,
                            'denominator' => $version->earn_denominator,
                            'base_points' => $basePoints,
                            'tier_id' => $tier?->id,
                            'tier_multiplier_numerator' => (int) ($tier->earn_multiplier_numerator ?? 1),
                            'tier_multiplier_denominator' => (int) ($tier->earn_multiplier_denominator ?? 1),
                        ],
                        // Tier qualification tracks pre-multiplier activity so a
                        // tier's own multiplier cannot ratchet the account into
                        // an ever-higher tier.
                        'qualifying_points_delta' => $basePoints,
                        'qualifying_spend_minor_delta' => Money::toMinor($qualifyingSpend),
                    ],
                );

                $totalAwarded += $points;
                $primaryTransactionId ??= $transaction->id;
                $primaryLotId ??= $transaction->relationLoaded('pointLot') ? $transaction->getRelation('pointLot')?->id : null;
                $awardedItems[] = new AwardedItemResult($item->orderItemId, $points, $transaction->id);
            }

            // First-order bonus (one credit for the whole order, idempotent).
            $bonusPoints = min((int) $version->first_order_bonus_points, $orderLimit - $totalAwarded, $dailyLimit - $totalAwarded);
            if ($hasQualifyingItem && $isFirstQualifyingOrder && $version->first_order_bonus_enabled && $bonusPoints > 0) {
                $bonusSourceKey = 'earn:first-order:'.$data->orderId;
                $bonusExisting = $this->ledger->findTransactionBySourceEventKey($data->tenantId, $bonusSourceKey);
                if ($bonusExisting === null) {
                    $bonusExpiresAt = $version->expiry_days !== null ? now()->addDays($version->expiry_days) : null;
                    $this->ledgerService->post(
                        tenantId: $data->tenantId,
                        accountId: $account->id,
                        type: LoyaltyTransactionType::FIRST_ORDER_BONUS,
                        signedPoints: $bonusPoints,
                        idempotencyKey: 'earn:'.$bonusSourceKey,
                        sourceEventKey: $bonusSourceKey,
                        programVersionId: $version->id,
                        context: [
                            'reference_type' => 'order',
                            'reference_id' => $data->orderId,
                            'expires_at' => $bonusExpiresAt,
                        ],
                    );
                    $totalAwarded += $bonusPoints;
                }
            }

            $evaluateAccountId = $hasQualifyingItem ? (int) $account->id : null;

            return new AwardResult($totalAwarded, $primaryTransactionId, $primaryLotId, $awardedItems, $wasReplay);
        }, 3);

        // BR-LY-013.5: qualification is re-evaluated after an eligible earning
        // event, not only by the nightly reconciliation job. Runs post-commit so
        // the evaluation reads the committed ledger.
        if ($evaluateAccountId !== null) {
            $this->tiers->evaluateForAccount($data->tenantId, $evaluateAccountId);
        }

        return $result;
    }

    private function resolveTier(int $tenantId, ?int $tierId): ?LoyaltyTier
    {
        if ($tierId === null) {
            return null;
        }

        /** @var LoyaltyTier|null */
        return $this->programs->tierQueryForTenant($tenantId)->find($tierId);
    }

    /**
     * BR-LY-005: earned_points = floor(base_points × tier_multiplier).
     * The multiplier is a rational pair so no floating-point value is involved.
     */
    private function applyTierMultiplier(int $basePoints, ?LoyaltyTier $tier): int
    {
        if ($basePoints <= 0 || $tier === null) {
            return max(0, $basePoints);
        }

        $numerator = max(1, (int) $tier->earn_multiplier_numerator);
        $denominator = max(1, (int) $tier->earn_multiplier_denominator);

        return intdiv($basePoints * $numerator, $denominator);
    }

    private function resolveActiveVersion(int $tenantId, int $programId, ?Carbon $qualifiedAt): LoyaltyProgramVersion
    {
        /** @var LoyaltyProgramVersion|null $version */
        $version = $this->programs->versionQueryForTenant($tenantId)
            ->where('loyalty_program_id', $programId)
            ->when($qualifiedAt === null, fn ($query) => $query->where('status', LoyaltyProgramVersionStatus::ACTIVE->value))
            ->when($qualifiedAt !== null, fn ($query) => $query
                ->whereIn('status', [LoyaltyProgramVersionStatus::ACTIVE->value, LoyaltyProgramVersionStatus::RETIRED->value])
                ->where(fn ($dates) => $dates->whereNull('effective_from')->orWhere('effective_from', '<=', $qualifiedAt))
                ->where(fn ($dates) => $dates->whereNull('effective_to')->orWhere('effective_to', '>', $qualifiedAt)))
            ->latest('version_number')
            ->first();
        if ($version === null) {
            throw new LoyaltyIneligibleException('No active loyalty program version is available.');
        }

        return $version;
    }

    private function isExcluded(LoyaltyProgramVersion $version, mixed $item): bool
    {
        $excludedProducts = array_map('intval', $version->excluded_product_ids ?? []);
        $excludedCategories = (array) ($version->excluded_category_ids ?? []);
        $categories = $item->categoryIds === [] ? [$item->categoryId] : $item->categoryIds;
        $excludedBrands = array_map('intval', $version->excluded_brand_ids ?? []);
        $excludedVendors = array_map('intval', $version->excluded_vendor_ids ?? []);

        return in_array($item->productId, $excludedProducts, true)
            || array_intersect($categories, $excludedCategories) !== []
            || in_array($item->brandId, $excludedBrands, true)
            || in_array($item->vendorId, $excludedVendors, true);
    }

    /**
     * Loyalty-funded discounts are excluded from qualifying spend per the rule
     * version's funding flags.
     */
    private function qualifyingSpend(LoyaltyProgramVersion $version, mixed $item): string
    {
        $components = bcsub($item->lineTotal, $item->orderDiscountAmount, 2);
        if (! $version->fund_tax) {
            $components = bcsub($components, $item->taxAmount, 2);
        }
        if ($version->fund_discount) {
            $components = bcadd($components, bcadd($item->discountAmount, $item->orderDiscountAmount, 2), 2);
        }
        // Loyalty-funded value never earns points, regardless of configurable
        // discount funding, preventing an earn-redeem loop.
        $components = bcsub($components, $item->loyaltyDiscountAmount, 2);

        return bccomp($components, '0.00', 2) < 0 ? '0.00' : $components;
    }

    /**
     * Rational earn ratio with floor rounding: points = floor(spend * num / den).
     */
    private function calculatePoints(LoyaltyProgramVersion $version, string $spend): int
    {
        if (bccomp($spend, '0.00', 2) <= 0) {
            return 0;
        }
        $scaled = bcmul($spend, (string) $version->earn_numerator, 8);

        return (int) bcdiv($scaled, (string) max($version->earn_denominator, 1), 0);
    }

    private function itemSourceKey(int $orderId, int $orderItemId): string
    {
        return 'order-delivered:'.$orderId.':item:'.$orderItemId;
    }
}
