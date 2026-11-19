<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Services\CommissionRuleService;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Backs spec US1 — rule authoring integrity: exactly-one-scope, same-tenant
 * reference validation, duplicate/ambiguous guard.
 */
class CommissionRuleIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private CommissionRuleService $service;

    private Tenant $tenant;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => 2,
            'commission_percentage' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->service = $this->app->make(CommissionRuleService::class);
    }

    public function test_tenant_wide_rule_creates_successfully(): void
    {
        $rule = $this->service->create($this->tenant->id, [
            'type' => 'percentage',
            'value' => '12.50',
            'priority' => 0,
        ]);

        $this->assertNotNull($rule->id);
        $this->assertSame('12.50', (string) $rule->value);
    }

    public function test_multi_scope_rule_rejected(): void
    {
        $this->expectException(InvalidTenantRelationshipException::class);

        // vendor_id AND category_id set simultaneously.
        $this->service->create($this->tenant->id, [
            'vendor_id' => $this->vendor->id,
            'category_id' => 1,
            'type' => 'percentage',
            'value' => '10.00',
        ]);
    }

    public function test_percentage_over_100_rejected(): void
    {
        $this->expectException(InvalidTenantRelationshipException::class);

        $this->service->create($this->tenant->id, [
            'type' => 'percentage',
            'value' => '150.00',
        ]);
    }

    public function test_type_only_update_validates_the_retained_value(): void
    {
        $rule = $this->service->create($this->tenant->id, [
            'type' => 'fixed',
            'value' => '150.00',
            'currency_id' => Currency::factory()->create()->id,
        ]);

        $this->expectException(InvalidTenantRelationshipException::class);
        try {
            $this->service->update($rule->id, $this->tenant->id, ['type' => 'percentage']);
        } finally {
            $this->assertSame('fixed', $rule->fresh()->type->value);
            $this->assertSame('150.00', $rule->fresh()->value);
        }
    }

    public function test_fixed_value_only_update_uses_the_retained_type(): void
    {
        $rule = $this->service->create($this->tenant->id, [
            'type' => 'fixed',
            'value' => '90.00',
            'currency_id' => Currency::factory()->create()->id,
        ]);

        $updated = $this->service->update($rule->id, $this->tenant->id, ['value' => '150.00']);

        $this->assertSame('150.00', $updated->value);
    }

    public function test_negative_value_rejected(): void
    {
        $this->expectException(InvalidTenantRelationshipException::class);

        $this->service->create($this->tenant->id, [
            'type' => 'percentage',
            'value' => '-5.00',
        ]);
    }

    public function test_foreign_tenant_vendor_rejected(): void
    {
        $otherVendor = Vendor::factory()->create();
        // No tenant_vendors row for $otherVendor in $this->tenant.

        $this->expectException(InvalidTenantRelationshipException::class);

        $this->service->create($this->tenant->id, [
            'vendor_id' => $otherVendor->id,
            'type' => 'percentage',
            'value' => '10.00',
        ]);
    }

    public function test_duplicate_active_rule_at_same_scope_and_priority_rejected(): void
    {
        $this->service->create($this->tenant->id, [
            'type' => 'percentage',
            'value' => '10.00',
            'priority' => 0,
        ]);

        $this->expectException(InvalidTenantRelationshipException::class);

        $this->service->create($this->tenant->id, [
            'type' => 'percentage',
            'value' => '15.00',
            'priority' => 0,
        ]);
    }

    public function test_deactivate_then_reactivate_works(): void
    {
        $rule = $this->service->create($this->tenant->id, [
            'type' => 'percentage',
            'value' => '10.00',
            'priority' => 0,
        ]);

        $deactivated = $this->service->deactivate($rule->id, $this->tenant->id);
        $this->assertSame('inactive', $deactivated->status->value);

        $reactivated = $this->service->activate($rule->id, $this->tenant->id);
        $this->assertSame('active', $reactivated->status->value);
    }

    public function test_activation_and_status_only_update_reject_a_occupied_rule_slot(): void
    {
        $initial = $this->service->create($this->tenant->id, ['type' => 'percentage', 'value' => '10.00']);
        $this->service->deactivate($initial->id, $this->tenant->id);
        $this->service->create($this->tenant->id, ['type' => 'percentage', 'value' => '20.00']);

        try {
            $this->service->activate($initial->id, $this->tenant->id);
            $this->fail('Activation should reject a conflicting active rule.');
        } catch (InvalidTenantRelationshipException) {
            $this->assertSame('inactive', $initial->fresh()->status->value);
        }

        $this->expectException(InvalidTenantRelationshipException::class);
        $this->service->update($initial->id, $this->tenant->id, ['status' => 'active']);
    }

    public function test_find_for_tenant_returns_null_for_foreign_tenant_rule(): void
    {
        $otherTenant = Tenant::factory()->create();
        $rule = CommissionRule::create([
            'tenant_id' => $otherTenant->id,
            'type' => 'percentage',
            'value' => '10.00',
            'priority' => 0,
            'status' => 'active',
        ]);

        $found = $this->service->findForTenant($rule->id, $this->tenant->id);
        $this->assertNull($found);
    }
}
