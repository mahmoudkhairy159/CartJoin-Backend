<?php

declare(strict_types=1);

namespace Modules\Commission\App\Resolvers;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Enums\CommissionRuleScope;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Exceptions\AmbiguousCommissionRuleException;
use Modules\Commission\App\Exceptions\CommissionConfigurationMissingException;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Repositories\CommissionRuleRepository;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Commission\App\Support\CommissionPolicy;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;

/**
 * Resolves the commission rate deterministically:
 *
 *   1. Highest priority active rule
 *   2. On priority tie, most specific scope: product > category > vendor > tenant-wide
 *      then an exact currency before an unscoped rule
 *   3. tenant_vendors.commission_percentage (approved contracts)
 *   4. Platform default (default_commission_percentage setting)
 *   5. Config fallback
 *
 * Throws AmbiguousCommissionRuleException when two fully-identical rules tie.
 * Never silently picks.
 */
final class CommissionRuleResolver
{
    private const SPECIFICITY = [
        CommissionRuleScope::PRODUCT->value => 4,
        CommissionRuleScope::CATEGORY->value => 3,
        CommissionRuleScope::VENDOR->value => 2,
        CommissionRuleScope::TENANT->value => 1,
    ];

    public function __construct(
        private readonly CommissionRuleRepository $ruleRepository,
        private readonly CommissionPolicy $policy,
        private readonly Container $container,
    ) {}

    public function resolve(
        int $tenantId,
        int $vendorId,
        ?int $productId = null,
        ?int $categoryId = null,
        ?int $currencyId = null,
        ?DateTimeInterface $asOf = null,
    ): ResolvedRate {
        $trace = [];
        $instant = CarbonImmutable::instance($asOf ?? now())->utc();
        $resolvedAt = $instant->toIso8601String();

        // ---- Tier 1: explicit active rules for this tenant --------------
        $candidates = $this->ruleRepository->activeCandidates($tenantId, $vendorId, $productId, $categoryId, $currencyId, $instant);

        if ($candidates->isNotEmpty()) {
            $winner = $this->pickWinner($candidates, $trace);

            if ($winner !== null) {
                $scope = $this->scopeOf($winner);
                $source = $this->sourceForScope($scope);

                return new ResolvedRate(
                    type: $winner->type,
                    value: CommissionMath::normalizeScale($winner->value),
                    source: $source,
                    ruleId: $winner->id,
                    priority: $winner->priority,
                    specificity: self::SPECIFICITY[$scope->value] ?? 1,
                    trace: $trace,
                    currencyId: $winner->currency_id === null ? null : (int) $winner->currency_id,
                    fixedAmount: $winner->fixed_amount,
                    minimumAmount: $winner->minimum_amount,
                    effectiveFrom: ($winner->effective_from ?? $winner->created_at)?->toIso8601String(),
                    effectiveUntil: $winner->effective_until?->toIso8601String(),
                    asOf: $resolvedAt,
                );
            }
        } else {
            $trace[] = ['tier' => 'rules', 'result' => 'no_candidates'];
        }

        // ---- Tier 2: vendor-tenant contract default ---------------------
        $contract = TenantVendor::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->first();

        if ($contract !== null) {
            $trace[] = [
                'tier' => 'vendor_contract',
                'result' => 'matched',
                'commission_percentage' => (string) $contract->commission_percentage,
            ];

            // A 0.00 contract rate is a valid resolution (free vendor), not an error.
            return new ResolvedRate(
                type: CommissionRuleType::PERCENTAGE,
                value: CommissionMath::normalizeScale($contract->commission_percentage),
                source: CommissionResolutionSource::VENDOR_CONTRACT,
                ruleId: null,
                priority: 0,
                specificity: 0,
                trace: $trace,
                asOf: $resolvedAt,
            );
        }

        $trace[] = ['tier' => 'vendor_contract', 'result' => 'no_contract'];

        // ---- Tier 3: platform default -----------------------------------
        $platformDefault = $this->readPlatformDefault($trace);
        if ($platformDefault !== null) {
            return new ResolvedRate(
                type: CommissionRuleType::PERCENTAGE,
                value: CommissionMath::normalizeScale($platformDefault),
                source: CommissionResolutionSource::PLATFORM_DEFAULT,
                ruleId: null,
                priority: 0,
                specificity: 0,
                trace: $trace,
                asOf: $resolvedAt,
            );
        }

        // ---- Tier 4: config fallback ------------------------------------
        $fallback = $this->policy->defaultPercentageFallback();

        // A non-zero config fallback is itself a legitimate resolution.
        // A zero fallback combined with NO tier matching at all means the
        // marketplace has no commission configuration for this vendor —
        // throw rather than silently returning a 0% commission, so a
        // misconfiguration surfaces loudly.
        $anyTierMatched = ! $this->allTiersEmpty($trace);
        if (! $anyTierMatched && CommissionMath::cmp($fallback, '0') === 0) {
            $trace[] = ['tier' => 'config_default', 'result' => 'empty', 'value' => $fallback];
            throw CommissionConfigurationMissingException::forVendor($tenantId, $vendorId);
        }

        $trace[] = ['tier' => 'config_default', 'result' => 'matched', 'value' => $fallback];

        return new ResolvedRate(
            type: CommissionRuleType::PERCENTAGE,
            value: $fallback,
            source: CommissionResolutionSource::CONFIG_DEFAULT,
            ruleId: null,
            priority: 0,
            specificity: 0,
            trace: $trace,
            asOf: $resolvedAt,
        );
    }

    /**
     * Apply priority, scope specificity and currency specificity.
     *
     * @param  Collection<int, CommissionRule>  $candidates
     */
    private function pickWinner($candidates, array &$trace): ?CommissionRule
    {
        $sorted = $candidates->sortByDesc(function (CommissionRule $rule): array {
            return [$rule->priority, $this->specificityOf($rule), $rule->currency_id !== null];
        })->values();

        $winner = $sorted->first();
        if ($winner === null) {
            return null;
        }

        $winnerSpecificity = $this->specificityOf($winner);

        // At this point a scoped candidate can only match the requested currency.
        $twins = $sorted->filter(function (CommissionRule $rule) use ($winner, $winnerSpecificity): bool {
            return $rule->id !== $winner->id
                && $rule->priority === $winner->priority
                && $this->specificityOf($rule) === $winnerSpecificity
                && $rule->currency_id === $winner->currency_id;
        });

        if ($twins->isNotEmpty()) {
            $ids = [$winner->id, ...$twins->pluck('id')->all()];
            $trace[] = [
                'tier' => 'rules',
                'result' => 'ambiguous',
                'rule_ids' => $ids,
            ];
            throw AmbiguousCommissionRuleException::forRules($ids);
        }

        $trace[] = [
            'tier' => 'rules',
            'result' => 'matched',
            'rule_id' => $winner->id,
            'scope' => $this->scopeOf($winner)->value,
            'priority' => $winner->priority,
        ];

        return $winner;
    }

    private function specificityOf(CommissionRule $rule): int
    {
        return self::SPECIFICITY[$this->scopeOf($rule)->value] ?? 1;
    }

    private function scopeOf(CommissionRule $rule): CommissionRuleScope
    {
        if ($rule->product_id !== null) {
            return CommissionRuleScope::PRODUCT;
        }
        if ($rule->category_id !== null) {
            return CommissionRuleScope::CATEGORY;
        }
        if ($rule->vendor_id !== null) {
            return CommissionRuleScope::VENDOR;
        }

        return CommissionRuleScope::TENANT;
    }

    private function sourceForScope(CommissionRuleScope $scope): CommissionResolutionSource
    {
        return match ($scope) {
            CommissionRuleScope::PRODUCT => CommissionResolutionSource::PRODUCT_RULE,
            CommissionRuleScope::CATEGORY => CommissionResolutionSource::CATEGORY_RULE,
            CommissionRuleScope::VENDOR => CommissionResolutionSource::VENDOR_RULE,
            CommissionRuleScope::TENANT => CommissionResolutionSource::TENANT_RULE,
        };
    }

    /**
     * Lazy, degrade-safe read of the platform setting. Settings may be
     * unbound in a stripped install; we fall through to config, never fatal.
     */
    private function readPlatformDefault(array &$trace): ?string
    {
        try {
            $service = $this->container->make(PlatformSettingServiceInterface::class);
            $value = $service->get('default_commission_percentage');

            if ($value !== null && $value !== '') {
                $trace[] = [
                    'tier' => 'platform_default',
                    'result' => 'matched',
                    'value' => (string) $value,
                ];

                return (string) $value;
            }

            $trace[] = ['tier' => 'platform_default', 'result' => 'unset'];

            return null;
        } catch (BindingResolutionException) {
            $trace[] = ['tier' => 'platform_default', 'result' => 'unbound'];

            return null;
        }
    }

    /**
     * True when no tier produced any configuration at all.
     */
    private function allTiersEmpty(array $trace): bool
    {
        foreach ($trace as $entry) {
            $result = $entry['result'] ?? null;
            if ($result === 'matched') {
                return false;
            }
        }

        return true;
    }
}
