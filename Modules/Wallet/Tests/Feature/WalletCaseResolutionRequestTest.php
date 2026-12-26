<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Tests\TestCase;

final class WalletCaseResolutionRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolution_uses_the_route_case_authenticated_actor_and_current_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $case = (string) Str::uuid();
        $key = (string) Str::uuid();
        $url = "/api/tenant/v1/wallet/reconciliation-cases/$case/resolve";
        $this->mock(WalletReportingServiceInterface::class)->expects('resolveCase')
            ->with($tenant->id, $case, 'Verified', TenantAdmin::class, $actor->id, 2, $key)
            ->andReturn([]);

        $this->actingAs($actor, 'tenant-api')->postJson($url, ['revision' => 0, 'request_key' => 'bad'])
            ->assertUnprocessable()->assertJsonValidationErrors(['resolution_note', 'revision', 'request_key']);
        $this->postJson($url, [
            'resolution_note' => 'Verified',
            'revision' => '2',
            'request_key' => $key,
            'tenant_id' => 999,
            'actor_id' => 999,
        ])->assertOk();
    }
}
