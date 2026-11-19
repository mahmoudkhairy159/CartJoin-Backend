<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionRuleServiceInterface;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Exceptions\CommissionConfigurationException;
use Modules\Commission\App\Exceptions\CommissionRuleInUseException;
use Modules\Commission\App\Exceptions\CommissionRuleTermsException;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Repositories\CommissionRuleRepository;
use Modules\Commission\App\Support\CommissionMath;

/**
 * Commission rule CRUD with the integrity guards that the database cannot
 * express (research.md R8):
 *
 *   - exactly-one-scope validation
 *   - same-tenant reference validation for vendor/product/category
 *   - serialized changes to active rules, including activation
 *   - referenced-rule delete block
 */
class CommissionRuleService implements CommissionRuleServiceInterface
{
    private const DEFAULTS = [
        'vendor_id' => null,
        'product_id' => null,
        'category_id' => null,
        'currency_id' => null,
        'type' => CommissionRuleType::PERCENTAGE->value,
        'value' => null,
        'fixed_amount' => null,
        'minimum_amount' => null,
        'priority' => 0,
        'status' => CommissionRuleStatus::ACTIVE->value,
        'effective_from' => null,
        'effective_until' => null,
    ];

    private const SELECTOR = ['vendor_id', 'product_id', 'category_id', 'currency_id', 'priority'];

    public function __construct(
        private readonly CommissionRuleRepository $ruleRepository,
    ) {}

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->ruleRepository->listForTenant($tenantId, $filters, $perPage);
    }

    public function findForTenant(int $ruleId, int $tenantId): ?CommissionRule
    {
        return $this->ruleRepository->findForTenant($ruleId, $tenantId);
    }

    public function create(int $tenantId, array $data): CommissionRule
    {
        return DB::transaction(function () use ($tenantId, $data): CommissionRule {
            $this->ruleRepository->lockTenantForWrites($tenantId);

            return $this->createLocked($tenantId, $data, CarbonImmutable::now('UTC')->floorSecond());
        }, 3);
    }

    public function createBulk(int $tenantId, array $rules): array
    {
        return DB::transaction(function () use ($tenantId, $rules): array {
            $this->ruleRepository->lockTenantForWrites($tenantId);
            $now = CarbonImmutable::now('UTC')->floorSecond();
            $created = [];

            foreach ($rules as $index => $data) {
                try {
                    $created[] = $this->createLocked($tenantId, $data, $now);
                } catch (CommissionConfigurationException $exception) {
                    $field = $exception instanceof CommissionRuleTermsException ? '.'.$exception->field : '';
                    throw new CommissionRuleTermsException("rules.{$index}{$field}", $exception->getMessage());
                }
            }

            $predecessorIds = array_column($created, 'replaces_rule_id');
            foreach ($created as $rule) {
                $rule->setAttribute('has_successor', in_array($rule->id, $predecessorIds, true));
            }

            return $created;
        }, 3);
    }

    private function createLocked(int $tenantId, array $data, CarbonImmutable $now): CommissionRule
    {
        $attributes = array_replace(self::DEFAULTS, array_intersect_key($data, self::DEFAULTS));
        $attributes['priority'] ??= self::DEFAULTS['priority'];
        $attributes['status'] ??= self::DEFAULTS['status'];
        $attributes = $this->normalizeTerms($attributes);

        if ($attributes['effective_from']?->lt($now)) {
            throw CommissionRuleTermsException::invalid('effective_from', 'rule-backdated');
        }

        $replacesId = $data['replaces_rule_id'] ?? null;
        if ($replacesId !== null) {
            if (filter_var($replacesId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw CommissionRuleTermsException::invalid('replaces_rule_id', 'rule-invalid-replacement');
            }

            $this->closePredecessor($tenantId, (int) $replacesId, $attributes, $now);
        }
        $this->validateRule($tenantId, $attributes, $attributes['effective_from'] ?? $now);

        return CommissionRule::create(['tenant_id' => $tenantId, 'replaces_rule_id' => $replacesId] + $attributes);
    }

    public function update(int $ruleId, int $tenantId, array $data): CommissionRule
    {
        return DB::transaction(function () use ($ruleId, $tenantId, $data): CommissionRule {
            $this->ruleRepository->lockTenantForWrites($tenantId);
            $rule = $this->requireForTenant($ruleId, $tenantId);
            $now = CarbonImmutable::now('UTC')->floorSecond();
            $current = $this->currentTerms($rule);
            $isActive = $rule->status === CommissionRuleStatus::ACTIVE;
            $started = ! $rule->effective_from?->gt($now);
            $isDated = $rule->effective_from !== null || $rule->effective_until !== null;
            $hasSuccessor = (bool) $rule->has_successor;

            // The dedicated deactivation route can retire a stored invalid
            // rule without authoring or revalidating its historical terms.
            if ($data === ['status' => CommissionRuleStatus::INACTIVE->value]) {
                return $this->retire($rule, $now, $isActive && $started && $isDated, $hasSuccessor);
            }
            if ($data === ['status' => CommissionRuleStatus::ACTIVE->value] && $rule->effective_until?->lte($now)) {
                throw CommissionRuleTermsException::invalid('status', 'rule-history-locked');
            }

            $attributes = $this->normalizeTerms(array_replace($current, array_intersect_key($data, $current)));
            $historyProtected = $isActive && $started && ($isDated
                || $attributes['effective_from'] !== null || $attributes['effective_until'] !== null);
            $legacyCurrencylessFixed = $rule->type === CommissionRuleType::FIXED && $rule->currency_id === null;
            $this->validateUpdate($rule, $current, $attributes, $now, $historyProtected, $hasSuccessor);
            $this->validateRule(
                $tenantId,
                $attributes,
                $attributes['effective_from'] ?? $rule->created_at,
                $ruleId,
                $legacyCurrencylessFixed,
            );
            $rule->update($attributes);

            return $rule->fresh()->setAttribute('has_successor', $hasSuccessor);
        }, 3);
    }

    public function activate(int $ruleId, int $tenantId): CommissionRule
    {
        return $this->update($ruleId, $tenantId, ['status' => CommissionRuleStatus::ACTIVE->value]);
    }

    public function deactivate(int $ruleId, int $tenantId): CommissionRule
    {
        return $this->update($ruleId, $tenantId, ['status' => CommissionRuleStatus::INACTIVE->value]);
    }

    /**
     * Hard-delete is blocked when historical commission rows reference the
     * rule; callers should deactivate instead.
     */
    public function delete(int $ruleId, int $tenantId): void
    {
        DB::transaction(function () use ($ruleId, $tenantId): void {
            $this->ruleRepository->lockTenantForWrites($tenantId);
            $rule = $this->requireForTenant($ruleId, $tenantId);

            $hasHistoricalWindow = $rule->status === CommissionRuleStatus::ACTIVE
                && ($rule->effective_from !== null || $rule->effective_until !== null)
                && ! $rule->effective_from?->isFuture();
            if ($hasHistoricalWindow || $rule->replaces_rule_id !== null
                || (bool) $rule->has_successor
                || $this->ruleRepository->isReferencedByCommission($tenantId, $ruleId)) {
                throw new CommissionRuleInUseException($ruleId);
            }

            $rule->delete();
        }, 3);
    }

    private function validateRule(
        int $tenantId,
        array $data,
        ?DateTimeInterface $startsAt,
        ?int $ruleId = null,
        bool $legacyCurrencylessFixed = false,
    ): void {
        if (! is_string($data['type']) || ! CommissionRuleType::isValidValue($data['type'])) {
            throw InvalidTenantRelationshipException::for('rule_type', 0);
        }
        if (! is_string($data['status']) || ! CommissionRuleStatus::isValidValue($data['status'])) {
            throw InvalidTenantRelationshipException::for('rule_status', 0);
        }
        if (filter_var($data['priority'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false) {
            throw InvalidTenantRelationshipException::for('rule_priority', 0);
        }
        $this->validateScope($data);
        $this->validateTenantReferences($tenantId, $data);
        $this->validateValueBounds($data, $legacyCurrencylessFixed);

        if ($startsAt !== null && $data['effective_until']?->lte($startsAt)) {
            throw CommissionRuleTermsException::invalid('effective_until', 'rule-invalid-window');
        }

        if ($data['status'] === CommissionRuleStatus::ACTIVE->value) {
            $conflict = $this->ruleRepository->activeConflict($tenantId, $data, $ruleId, $startsAt);
            if ($conflict !== null) {
                throw InvalidTenantRelationshipException::ruleOverlap($conflict);
            }
        }
    }

    private function closePredecessor(int $tenantId, int $ruleId, array $data, CarbonImmutable $now): void
    {
        $previous = $this->requireForTenant($ruleId, $tenantId);
        $start = $data['effective_from'];
        $previousStart = $previous->effective_from ?? $previous->created_at;

        if ($start === null || $start->lte($now)) {
            throw CommissionRuleTermsException::invalid('effective_from', 'rule-replacement-requires-future');
        }
        if ($data['status'] !== CommissionRuleStatus::ACTIVE->value
            || $previous->status !== CommissionRuleStatus::ACTIVE
            || ($previousStart !== null && $start->lte($previousStart))
            || $previous->effective_until?->lte($start)
            || (bool) $previous->has_successor
            || $this->different($this->currentTerms($previous), $data, self::SELECTOR)) {
            throw CommissionRuleTermsException::invalid('replaces_rule_id', 'rule-invalid-replacement');
        }

        $previous->update(['effective_until' => $start]);
    }

    private function retire(CommissionRule $rule, CarbonImmutable $now, bool $preserveHistory, bool $hasSuccessor): CommissionRule
    {
        if ($hasSuccessor || ($rule->replaces_rule_id !== null && ! $preserveHistory)) {
            throw CommissionRuleTermsException::invalid('status', 'rule-linked-window');
        }

        if ($preserveHistory) {
            if ($rule->effective_until === null || $rule->effective_until->gt($now)) {
                $rule->update(['effective_until' => $now]);
            }
        } else {
            $rule->update(['status' => CommissionRuleStatus::INACTIVE->value]);
        }

        return $rule->fresh();
    }

    private function validateUpdate(
        CommissionRule $rule,
        array $current,
        array $attributes,
        CarbonImmutable $now,
        bool $historyProtected,
        bool $hasSuccessor,
    ): void {
        $start = $attributes['effective_from'];
        $end = $attributes['effective_until'];
        if ($hasSuccessor || $rule->replaces_rule_id !== null) {
            $boundaries = [...self::SELECTOR, 'effective_from', 'status'];
            if ($hasSuccessor) {
                $boundaries[] = 'effective_until';
            }
            if ($this->different($current, $attributes, $boundaries)) {
                throw CommissionRuleTermsException::invalid('effective_from', 'rule-linked-window');
            }
        }
        if ($historyProtected) {
            $pastTerms = array_diff(array_keys(self::DEFAULTS), ['effective_until']);
            if ($this->different($current, $attributes, $pastTerms)) {
                throw CommissionRuleTermsException::invalid('effective_from', 'rule-history-locked');
            }
            if ($end != $current['effective_until'] && ($end === null || $end->lte($now)
                || $current['effective_until']?->lt($end))) {
                throw CommissionRuleTermsException::invalid('effective_until', 'rule-history-locked');
            }
        }
        $activating = $rule->status !== CommissionRuleStatus::ACTIVE && $attributes['status'] === CommissionRuleStatus::ACTIVE->value;
        if (($start != $current['effective_from'] || $activating) && $start?->lt($now)) {
            throw CommissionRuleTermsException::invalid('effective_from', 'rule-backdated');
        }
        if (($end != $current['effective_until'] || $activating) && $end?->lte($now)) {
            throw CommissionRuleTermsException::invalid('effective_until', 'rule-backdated');
        }
    }

    private function currentTerms(CommissionRule $rule): array
    {
        $attributes = $rule->only(array_keys(self::DEFAULTS));
        $attributes['type'] = $rule->type->value;
        $attributes['status'] = $rule->status->value;

        return $attributes;
    }

    private function normalizeTerms(array $attributes): array
    {
        foreach (['effective_from', 'effective_until'] as $field) {
            $value = $attributes[$field];
            if ($value instanceof DateTimeInterface) {
                $attributes[$field] = CarbonImmutable::instance($value)->utc();
            } elseif ($value !== null) {
                if (! is_string($value)
                    || ! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}(?::[0-9]{2})?(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/', $value)) {
                    throw CommissionRuleTermsException::invalid($field, 'rule-invalid-datetime');
                }
                $parsed = date_parse($value);
                if ($parsed['warning_count'] > 0 || $parsed['error_count'] > 0) {
                    throw CommissionRuleTermsException::invalid($field, 'rule-invalid-datetime');
                }
                $date = CarbonImmutable::parse($value)->utc();
                if ($date->year < 1000 || $date->year > 9999) {
                    throw CommissionRuleTermsException::invalid($field, 'rule-invalid-datetime');
                }
                $attributes[$field] = $date;
            }
        }

        foreach (['vendor_id', 'category_id', 'product_id', 'currency_id', 'priority'] as $field) {
            if ($attributes[$field] !== null && filter_var($attributes[$field], FILTER_VALIDATE_INT) !== false) {
                $attributes[$field] = (int) $attributes[$field];
            }
        }

        foreach (['value', 'fixed_amount', 'minimum_amount'] as $field) {
            $value = $attributes[$field];
            if ($value === null && $field !== 'value') {
                continue;
            }
            if (! is_scalar($value) || ! preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', (string) $value)
                || CommissionMath::cmp($value, '99999999.99') > 0) {
                if ($field === 'value') {
                    throw InvalidTenantRelationshipException::for('rule_value', 0);
                }

                throw CommissionRuleTermsException::invalid($field, 'rule-invalid-amount');
            }
            $attributes[$field] = CommissionMath::normalizeScale($value);
        }

        return $attributes;
    }

    private function different(array $current, array $candidate, array $fields): bool
    {
        foreach ($fields as $field) {
            $before = $current[$field];
            $after = $candidate[$field];
            if ($before instanceof DateTimeInterface && $after instanceof DateTimeInterface ? $before != $after : $before !== $after) {
                return true;
            }
        }

        return false;
    }

    private function requireForTenant(int $ruleId, int $tenantId): CommissionRule
    {
        $rule = $this->ruleRepository->findForTenant($ruleId, $tenantId);
        if ($rule === null) {
            abort(404, __('commission::app.rules.not-found'));
        }

        return $rule;
    }

    /**
     * Exactly one of (product_id, category_id, vendor_id) must be set, or
     * all three null (tenant-wide).
     */
    private function validateScope(array $data): void
    {
        $set = 0;
        foreach (['product_id', 'category_id', 'vendor_id'] as $col) {
            if ($data[$col] === null) {
                continue;
            }

            if (filter_var($data[$col], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw InvalidTenantRelationshipException::for('commission_rule_scope', 0);
            }
            $set++;
        }

        if ($set > 1) {
            throw InvalidTenantRelationshipException::for('commission_rule_scope', $set);
        }
    }

    /**
     * Tenant-scoped existence checks — never bare `exists` rules, because a
     * foreign tenant's id would leak.
     */
    private function validateTenantReferences(int $tenantId, array $data): void
    {
        if ($data['currency_id'] !== null && (! is_int($data['currency_id']) || $data['currency_id'] < 1
            || ! DB::table('currencies')->where('id', $data['currency_id'])->exists())) {
            throw CommissionRuleTermsException::invalid('currency_id', 'rule-invalid-currency');
        }

        if (! empty($data['vendor_id'])) {
            $exists = DB::table('tenant_vendors')
                ->where('tenant_id', $tenantId)
                ->where('vendor_id', $data['vendor_id'])
                ->exists();
            if (! $exists) {
                throw InvalidTenantRelationshipException::for('vendor', (int) $data['vendor_id']);
            }
        }

        if (! empty($data['product_id'])) {
            // Tenant-scoped existence check — REQ-057-001 explicitly forbids
            // a bare `exists`, which would let a rule reference another
            // tenant's product and leak its existence.
            $exists = DB::table('products')
                ->where('id', $data['product_id'])
                ->where('tenant_id', $tenantId)
                ->exists();
            if (! $exists) {
                throw InvalidTenantRelationshipException::for('product', (int) $data['product_id']);
            }
        }

        if (! empty($data['category_id'])) {
            $exists = DB::table('categories')
                ->where('id', $data['category_id'])
                ->where('tenant_id', $tenantId)
                ->exists();
            if (! $exists) {
                throw InvalidTenantRelationshipException::for('category', (int) $data['category_id']);
            }
        }
    }

    private function validateValueBounds(array $data, bool $legacyCurrencylessFixed): void
    {
        $type = $data['type'];
        $fixed = $type === CommissionRuleType::FIXED->value;
        if ($fixed && $data['fixed_amount'] !== null) {
            throw CommissionRuleTermsException::invalid('fixed_amount', 'rule-extra-flat-percentage-only');
        }
        if ($data['currency_id'] === null && (($fixed && ! $legacyCurrencylessFixed)
            || $data['fixed_amount'] !== null || $data['minimum_amount'] !== null)) {
            throw CommissionRuleTermsException::invalid('currency_id', 'rule-currency-required');
        }
        if (! $fixed && CommissionMath::cmp($data['value'], '100') > 0) {
            throw InvalidTenantRelationshipException::for('rule_percentage', 100);
        }
    }
}
