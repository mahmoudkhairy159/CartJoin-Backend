<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Reports\App\Contracts\BranchOperationsInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class BranchOperationsValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_summary_rejects_tenant_overrides_and_passes_typed_filters_to_the_report(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $url = '/api/tenant/v1/reports/branch-operations';
        $this->mock(BranchOperationsInterface::class)->expects('summarize')
            ->with($tenant->id, 4, 7)->andReturn(new LengthAwarePaginator([], 0, 7));

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($actor, 'tenant-api')->getJson($url.'?tenant_id=999&branch_id=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['tenant_id', 'branch_id']);
        $this->getJson($url.'?branch_id=4&per_page=7')->assertOk();
    }
}
