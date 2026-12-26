<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Webhook\Tests\Feature\Concerns\BuildsWebhookFixtures;
use Tests\TestCase;

final class WebhookQueryTest extends TestCase
{
    use BuildsWebhookFixtures, RefreshDatabase;

    public function test_platform_queries_enforce_scalar_filters_and_keep_named_delivery_statuses(): void
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $this->actingAs(Admin::create([
            'name' => 'Reviewer', 'username' => 'webhook_filter', 'email' => 'review@example.test',
            'phone' => '5300000003', 'password' => 'test-only', 'role_id' => $role->id, 'is_active' => 1,
        ]), 'admin-api');
        $url = '/api/admin/v1/webhooks';
        $this->getJson($url.'/deliveries?status=failed&tenantId=1')->assertOk();
        $this->getJson($url.'/deliveries?status[]=2&tenantId[]=1')->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'tenantId']);
        $this->getJson($url.'?event[]=invalid&blocked=3')->assertUnprocessable()
            ->assertJsonValidationErrors(['event', 'blocked']);
        $this->getJson($url.'/delivery-metrics?tenantId[]=1')->assertUnprocessable();
    }

    public function test_tenant_queries_ignore_foreign_scope_and_reject_invalid_event_filters(): void
    {
        $tenant = $this->webhookTenant();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');
        $own = $this->webhookFor($tenant);
        $foreign = $this->webhookFor($this->webhookTenant());
        $url = '/api/tenant/v1/webhooks';
        $this->getJson($url.'?tenantId='.$foreign->tenant_id)->assertOk()
            ->assertJsonFragment(['id' => $own->id])->assertJsonMissing(['id' => $foreign->id]);
        $this->getJson($url.'?event[]=invalid')->assertUnprocessable()->assertJsonValidationErrors('event');
    }
}
