<?php

declare(strict_types=1);

namespace Modules\ContactMessage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\ContactMessage\App\Enums\ContactMessageStatus;
use Modules\ContactMessage\App\Models\ContactMessage;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-041-007 — Admin, Tenant, and User CRUD coverage, auth gates,
 * validation, tenant-scoping, and submission.
 */
class ContactMessageControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Admin $platformAdmin;

    private TenantAdmin $tenantAdminA;

    private User $userA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'CM_A',
            'email' => 'cm-a@example.test',
            'phone' => '+9000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'CM_B',
            'email' => 'cm-b@example.test',
            'phone' => '+9000000002',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'cm_platform_admin',
            'email' => 'cm.platform@example.test',
            'phone' => '9100000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A Admin',
            'username' => 'cm_tenant_a',
            'email' => 'cm.tenant.a@example.test',
            'phone' => '+9200000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->userA = User::create([
            'name' => 'User A',
            'username' => 'cm_user_a',
            'email' => 'cm.user.a@example.test',
            'phone' => '+9300000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function createMessage(int $tenantId, int $userId, array $overrides = []): ContactMessage
    {
        return ContactMessage::create(array_merge([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'name' => 'Test User',
            'email' => 'test@example.test',
            'phone' => '+9990000001',
            'subject' => 'Test Subject',
            'message' => 'Test message body',
            'status' => ContactMessageStatus::NEW,
        ], $overrides));
    }

    private function submissionPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'John Doe',
            'phone' => '+9990000002',
            'message' => 'I need help with my order.',
        ], $overrides);
    }

    // ─── User: Submission ────────────────────────────────────────────────

    public function test_user_store_creates_contact_message(): void
    {
        $response = $this->actingAs($this->userA, 'user-api')
            ->postJson('/api/user/v1/contact-messages', $this->submissionPayload());

        $response->assertCreated();
        $this->assertDatabaseHas('contact_messages', [
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'status' => ContactMessageStatus::NEW->value,
        ]);
    }

    public function test_user_store_strips_tenant_id_from_body(): void
    {
        $this->actingAs($this->userA, 'user-api')
            ->postJson('/api/user/v1/contact-messages', array_merge($this->submissionPayload(), [
                'tenant_id' => $this->tenantB->id,
            ]))
            ->assertCreated();

        $this->assertDatabaseMissing('contact_messages', [
            'tenant_id' => $this->tenantB->id,
        ]);
        $this->assertDatabaseHas('contact_messages', [
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    public function test_user_store_validates_required_fields(): void
    {
        $this->actingAs($this->userA, 'user-api')
            ->postJson('/api/user/v1/contact-messages', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'phone', 'message']);
    }

    public function test_user_store_requires_authentication(): void
    {
        $this->postJson('/api/user/v1/contact-messages', $this->submissionPayload())
            ->assertUnauthorized();
    }

    // ─── User: Index & Show ─────────────────────────────────────────────

    public function test_user_index_lists_own_messages(): void
    {
        $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->userA, 'user-api')
            ->getJson('/api/user/v1/contact-messages')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_user_show_returns_own_message(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->userA, 'user-api')
            ->getJson('/api/user/v1/contact-messages/'.$msg->id)
            ->assertOk()
            ->assertJsonPath('data.id', $msg->id);
    }

    public function test_user_show_returns_404_for_other_user_message(): void
    {
        $otherUser = User::create([
            'name' => 'Other User',
            'username' => 'cm_user_other',
            'email' => 'cm.user.other@example.test',
            'phone' => '+9300000009',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
        ]);

        $msg = $this->createMessage($this->tenantA->id, $otherUser->id);

        $this->actingAs($this->userA, 'user-api')
            ->getJson('/api/user/v1/contact-messages/'.$msg->id)
            ->assertNotFound();
    }

    // ─── Admin: CRUD ────────────────────────────────────────────────────

    public function test_admin_index_lists_all_messages(): void
    {
        $this->createMessage($this->tenantA->id, $this->userA->id);
        $this->createMessage($this->tenantB->id, $this->userA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/contact-messages')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_admin_show_returns_message(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/contact-messages/'.$msg->id)
            ->assertOk()
            ->assertJsonPath('data.id', $msg->id);
    }

    public function test_admin_destroy_deletes_message(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->deleteJson('/api/admin/v1/contact-messages/'.$msg->id)
            ->assertOk();

        $this->assertDatabaseMissing('contact_messages', ['id' => $msg->id]);
    }

    public function test_admin_update_status_stamps_polymorphic_updated_by(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->patchJson('/api/admin/v1/contact-messages/'.$msg->id.'/update-status', [
                'status' => ContactMessageStatus::IN_REVIEW->value,
            ])
            ->assertOk();

        $msg->refresh();
        $this->assertEquals(ContactMessageStatus::IN_REVIEW, $msg->status);
        $this->assertEquals($this->platformAdmin->id, $msg->updated_by_id);
        $this->assertEquals(Admin::class, $msg->updated_by_type);
    }

    public function test_admin_update_status_validates_status(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->patchJson('/api/admin/v1/contact-messages/'.$msg->id.'/update-status', [
                'status' => 99,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_admin_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/contact-messages')
            ->assertUnauthorized();
    }

    public function test_admin_show_returns_404_for_missing(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/contact-messages/999999')
            ->assertNotFound();
    }

    // ─── Tenant: CRUD ──────────────────────────────────────────────────

    public function test_tenant_index_lists_own_tenant_messages(): void
    {
        $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/contact-messages')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_tenant_show_returns_own_tenant_message(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/contact-messages/'.$msg->id)
            ->assertOk()
            ->assertJsonPath('data.id', $msg->id);
    }

    public function test_tenant_show_returns_404_for_other_tenant(): void
    {
        $msg = $this->createMessage($this->tenantB->id, $this->userA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/contact-messages/'.$msg->id)
            ->assertNotFound();
    }

    public function test_tenant_update_status_stamps_polymorphic_updated_by(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson('/api/tenant/v1/contact-messages/'.$msg->id.'/update-status', [
                'status' => ContactMessageStatus::REPLIED->value,
            ])
            ->assertOk();

        $msg->refresh();
        $this->assertEquals(ContactMessageStatus::REPLIED, $msg->status);
        $this->assertEquals($this->tenantAdminA->id, $msg->updated_by_id);
        $this->assertEquals(TenantAdmin::class, $msg->updated_by_type);
    }

    public function test_tenant_destroy_deletes_own_tenant_message(): void
    {
        $msg = $this->createMessage($this->tenantA->id, $this->userA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/contact-messages/'.$msg->id)
            ->assertOk();

        $this->assertDatabaseMissing('contact_messages', ['id' => $msg->id]);
    }

    public function test_tenant_destroy_returns_404_for_other_tenant(): void
    {
        $msg = $this->createMessage($this->tenantB->id, $this->userA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/contact-messages/'.$msg->id)
            ->assertNotFound();
    }

    public function test_tenant_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/contact-messages')
            ->assertUnauthorized();
    }
}
