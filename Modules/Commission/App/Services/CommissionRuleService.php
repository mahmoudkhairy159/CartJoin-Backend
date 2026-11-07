<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Exceptions\CommissionRuleInUseException;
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
 *   - transactional ambiguity guard under lockForUpdate
 *   - referenced-rule delete block
 */
class CommissionRuleService
{
    public function __construct(
        private readonly CommissionRuleRepository $ruleRepository,
    ) {}

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = CommissionRule::where('tenant_id', $tenantId)
            ->with([
                'vendor.translations',
                'product.translations',
                'category.translations',
                'vendor.tenantVendors' => fn ($query) => $query
                    ->where('tenant_id', $tenantId)
                    ->select('id', 'vendor_id'),
            ])
            ->filter($filters)
            ->orderByDesc('priority')
            ->orderByDesc('created_at');

        return $query->paginate($perPage);
    }

    public function findForTenant(int $ruleId, int $tenantId): ?CommissionRule
    {
        return $this->ruleRepository->findForTenant($ruleId, $tenantId);
    }

    public function create(int $tenantId, array $data): CommissionRule
    {
        $this->validateScope($data);
        $this->validateTenantReferences($tenantId, $data);
        $this->validateValueBounds($data);

        // Ambiguity guard — single indexed read under a write lock.
        return DB::transaction(function () use ($tenantId, $data): CommissionRule {
            $priority = (int) ($data['priority'] ?? 0);
            $candidates = $this->ruleRepository->lockCandidatesForScope(
                $tenantId,
                isset($data['vendor_id']) ? (int) $data['vendor_id'] : null,
                isset($data['product_id']) ? (int) $data['product_id'] : null,
                isset($data['category_id']) ? (int) $data['category_id'] : null,
                $priority,
            );

            if ($candidates->isNotEmpty()) {
                // A rule at the same scope AND priority already exists.
                foreach ($candidates as $candidate) {
                    if ($this->sameScope($candidate, $data)) {
                        throw InvalidTenantRelationshipException::for('commission_rule', $candidate->id);
                    }
                }
            }

            return CommissionRule::create([
                'tenant_id' => $tenantId,
                'vendor_id' => $data['vendor_id'] ?? null,
                'product_id' => $data['product_id'] ?? null,
                'category_id' => $data['category_id'] ?? null,
                'type' => $data['type'] ?? CommissionRuleType::PERCENTAGE->value,
                'value' => CommissionMath::normalizeScale($data['value']),
                'priority' => $priority,
                'status' => $data['status'] ?? CommissionRuleStatus::ACTIVE->value,
            ]);
        });
    }

    public function update(int $ruleId, int $tenantId, array $data): CommissionRule
    {
        $rule = $this->requireForTenant($ruleId, $tenantId);

        $merged = array_merge([
            'vendor_id' => $rule->vendor_id,
            'product_id' => $rule->product_id,
            'category_id' => $rule->category_id,
        ], $data);

        $this->validateScope($merged);
        $this->validateTenantReferences($tenantId, $merged);
        $this->validateValueBounds($merged);

        return DB::transaction(function () use ($rule, $tenantId, $merged, $data): CommissionRule {
            $priority = (int) ($merged['priority'] ?? $rule->priority);

            // Only re-check ambiguity when scope or priority changes.
            $scopeChanged = $this->scopeChanged($rule, $merged) || $priority !== $rule->priority;
            if ($scopeChanged) {
                $candidates = $this->ruleRepository->lockCandidatesForScope(
                    $tenantId,
                    isset($merged['vendor_id']) ? (int) $merged['vendor_id'] : null,
                    isset($merged['product_id']) ? (int) $merged['product_id'] : null,
                    isset($merged['category_id']) ? (int) $merged['category_id'] : null,
                    $priority,
                );
                foreach ($candidates as $candidate) {
                    if ($candidate->id !== $rule->id && $this->sameScope($candidate, $merged)) {
                        throw InvalidTenantRelationshipException::for('commission_rule', $candidate->id);
                    }
                }
            }

            $rule->update([
                'vendor_id' => $merged['vendor_id'] ?? null,
                'product_id' => $merged['product_id'] ?? null,
                'category_id' => $merged['category_id'] ?? null,
                'type' => $data['type'] ?? $rule->type->value,
                'value' => isset($data['value']) ? CommissionMath::normalizeScale($data['value']) : $rule->value,
                'priority' => $priority,
                'status' => $data['status'] ?? $rule->status->value,
            ]);

            return $rule->fresh();
        });
    }

    public function activate(int $ruleId, int $tenantId): CommissionRule
    {
        $rule = $this->requireForTenant($ruleId, $tenantId);
        $rule->update(['status' => CommissionRuleStatus::ACTIVE->value]);

        return $rule->fresh();
    }

    public function deactivate(int $ruleId, int $tenantId): CommissionRule
    {
        $rule = $this->requireForTenant($ruleId, $tenantId);
        $rule->update(['status' => CommissionRuleStatus::INACTIVE->value]);

        return $rule->fresh();
    }

    /**
     * Hard-delete is blocked when historical commission rows reference the
     * rule; callers should deactivate instead.
     */
    public function delete(int $ruleId, int $tenantId): void
    {
        $rule = $this->requireForTenant($ruleId, $tenantId);

        if ($this->ruleRepository->isReferencedByCommission($ruleId)) {
            throw new CommissionRuleInUseException($ruleId);
        }

        $rule->delete();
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
            if (! empty($data[$col])) {
                $set++;
            }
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

    private function validateValueBounds(array $data): void
    {
        $type = $data['type'] ?? CommissionRuleType::PERCENTAGE->value;
        $value = CommissionMath::num($data['value'] ?? '0');

        if (CommissionMath::cmp($value, '0') < 0) {
            throw InvalidTenantRelationshipException::for('rule_value', 0);
        }

        if ($type === CommissionRuleType::PERCENTAGE->value && CommissionMath::cmp($value, '100') > 0) {
            throw InvalidTenantRelationshipException::for('rule_percentage', 100);
        }
    }

    private function sameScope(CommissionRule $rule, array $data): bool
    {
        return (int) $rule->vendor_id === (int) ($data['vendor_id'] ?? 0)
            && (int) $rule->product_id === (int) ($data['product_id'] ?? 0)
            && (int) $rule->category_id === (int) ($data['category_id'] ?? 0);
    }

    private function scopeChanged(CommissionRule $rule, array $data): bool
    {
        return (int) $rule->vendor_id !== (int) ($data['vendor_id'] ?? 0)
            || (int) $rule->product_id !== (int) ($data['product_id'] ?? 0)
            || (int) $rule->category_id !== (int) ($data['category_id'] ?? 0);
    }
}
