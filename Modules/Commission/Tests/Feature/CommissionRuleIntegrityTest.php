<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Services\CommissionRuleService;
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
