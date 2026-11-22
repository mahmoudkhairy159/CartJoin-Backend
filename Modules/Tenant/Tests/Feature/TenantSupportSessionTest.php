<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class TenantSupportSessionTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Review this tenant’s workspace setup.';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenant.support_sessions_enabled' => true]);
    }

    public function test_support_session_requires_platform_authentication_permission_and_reason(): void
    {
        $url = $this->url(Tenant::factory()->create());

        $this->postJson($url, ['reason' => self::REASON])->assertUnauthorized();
        $this->asAdmin($this->admin('read-only', ['tenants.show']))
            ->postJson($url, ['reason' => self::REASON])->assertForbidden();
        $this->asAdmin($this->admin('support', ['tenants.support-access']))
            ->postJson($url)->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        config(['tenant.support_sessions_enabled' => false]);
        $this->postJson($url, ['reason' => self::REASON])->assertNotFound();
    }

    public function test_support_view_is_scoped_to_the_issuer_and_tenant_and_revocation_is_audited(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $operator = $this->admin('operator', ['tenants.support-access']);
        $otherOperator = $this->admin('different', ['tenants.support-access']);
        $url = $this->url($tenant);

        $id = $this->asAdmin($operator)->postJson($url, ['reason' => self::REASON])
            ->assertCreated()->assertJsonPath('data.tenant_id', $tenant->id)->json('data.id');

        $this->getJson($this->url($otherTenant).'/'.$id)->assertNotFound();
        $this->asAdmin($otherOperator)->getJson($url.'/'.$id)->assertNotFound();
        $this->asAdmin($operator)->getJson($url.'/'.$id)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.tenant.id', $tenant->id)->assertJsonPath('data.counts.staff', 0)
            ->assertJsonMissingPath('data.tenant.email')->assertJsonMissingPath('data.token');

        $this->deleteJson($url.'/'.$id)->assertOk();
        $this->getJson($url.'/'.$id)->assertNotFound();

        foreach (['opened', 'viewed', 'revoked'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event' => 'tenant_support.'.$event, 'tenant_id' => $tenant->id, 'causer_id' => $operator->id]);
        }
    }

    public function test_support_view_expires_after_fifteen_minutes(): void
    {
        $url = $this->url(Tenant::factory()->create());
        $id = $this->asAdmin($this->admin('expiring', ['tenants.support-access']))
            ->postJson($url, ['reason' => self::REASON])->assertCreated()->json('data.id');

        $this->travel(16)->minutes();
        $this->getJson($url.'/'.$id)->assertNotFound();
    }

    public function test_support_view_cannot_be_restored_with_a_new_jwt_after_token_revocation(): void
    {
        $url = $this->url(Tenant::factory()->create());
        $operator = $this->admin('revoked', ['tenants.support-access']);
        $id = $this->asAdmin($operator)->postJson($url, ['reason' => self::REASON])->assertCreated()->json('data.id');

        $operator->revokeTokens();
        Auth::forgetGuards();

        $this->getJson($url.'/'.$id)->assertUnauthorized();
        $this->asAdmin($operator->refresh())->getJson($url.'/'.$id)->assertNotFound();
    }

    private function asAdmin(Admin $admin): static
    {
        $token = Auth::guard('admin-api')->login($admin->refresh());
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    private function url(Tenant $tenant): string
    {
        return '/api/admin/v1/tenants/'.$tenant->id.'/support-sessions';
    }

    private function admin(string $username, array $permissions): Admin
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => $permissions]);

        return Admin::create(['name' => 'Sandbox Operator', 'username' => $username, 'email' => $username.'@example.test',
            'phone' => '+2010'.substr((string) crc32($username), 0, 8), 'password' => 'Sandbox-test-12!',
            'role_id' => $role->id, 'is_active' => 1])->refresh();
    }
}
