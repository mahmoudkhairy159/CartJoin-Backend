<?php

declare(strict_types=1);

namespace Modules\SupportTicket\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class SupportTicketWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = '/api/user/v1/support-tickets';

    private const STAFF = '/api/tenant/v1/support-tickets';

    public function test_customer_submission_reaches_only_its_store_and_replays_safely(): void
    {
        $origin = Tenant::factory()->create();
        $store = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $origin->id]);
        $submission = ['subject' => 'Tracking question', 'description' => 'Please check my shipment.', 'topic' => 2];
        $headers = [...$this->storeHeader($store), 'Idempotency-Key' => 'test-tracking-question'];
        $this->actingAs($customer, 'user-api');

        $this->postJson(self::CUSTOMER, [], $headers)->assertUnprocessable()->assertJsonValidationErrors(['subject', 'description']);
        $created = $this->postJson(self::CUSTOMER, $submission, $headers)->assertCreated()
            ->assertJsonPath('data.status', SupportTicketStatus::SUBMITTED->value)->assertJsonPath('data.topic', 2);
        $id = $created->json('data.id');
        $this->postJson(self::CUSTOMER, $submission, $headers)->assertCreated()->assertJsonPath('data.id', $id);
        $this->postJson(self::CUSTOMER, [...$submission, 'subject' => 'Another case'], $headers)->assertConflict();
        $this->assertDatabaseHas('support_tickets', ['id' => $id, 'tenant_id' => $store->id, 'creator_id' => $customer->id]);
        $this->assertDatabaseCount('support_tickets', 1);
        $this->getJson(self::CUSTOMER.'/'.$id, $this->storeHeader($origin))->assertNotFound();

        $this->actingAs($this->staff($store), 'tenant-api')->getJson(self::STAFF, $this->storeHeader($store))
            ->assertOk()->assertJsonPath('data.data.0.id', $id);
        $this->actingAs($this->staff($origin), 'tenant-api')->getJson(self::STAFF.'/'.$id,
            [...$this->storeHeader($origin), 'Accept-Language' => 'ar'])->assertNotFound();
    }

    public function test_messages_and_attachments_respect_visibility_and_closed_follow_ups_preserve_history(): void
    {
        Storage::fake('s3');
        $store = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $store->id]);
        $headers = $this->storeHeader($store);
        $id = $this->actingAs($customer, 'user-api')->postJson(self::CUSTOMER, [
            'subject' => 'Delivery support', 'description' => 'One item was missing.',
        ], $headers)->assertCreated()->json('data.id');
        $staff = $this->staff($store);
        $internal = $this->actingAs($staff, 'tenant-api')->postJson(self::STAFF.'/'.$id.'/messages', [
            'body' => 'Ask the warehouse to investigate.', 'visibility' => 2,
        ], $headers)->assertCreated()->json('data.messages.0.id');
        $case = SupportTicket::query()->findOrFail($id);
        $path = "private-support/{$store->id}/{$id}/private-document";
        Storage::disk('s3')->put($path, 'Protected evidence');
        $file = $case->attachments()->create([
            'tenant_id' => $store->id, 'support_ticket_message_id' => $internal,
            'disk' => 's3', 'path' => $path, 'visibility' => 2, 'file_name' => 'evidence.pdf', 'size' => 18,
        ]);

        $this->get(self::STAFF.'/'.$id.'/attachments/'.$file->id, $headers)->assertDownload('evidence.pdf');
        $this->postJson(self::STAFF.'/'.$id.'/messages', ['body' => 'We are checking this.'], $headers)->assertCreated()
            ->assertJsonPath('data.status', SupportTicketStatus::REVIEWING->value);
        $this->patchJson(self::STAFF.'/'.$id.'/status', ['status' => 3, 'version' => 1], $headers)->assertConflict();
        $this->patchJson(self::STAFF.'/'.$id.'/status', ['status' => 3], $headers)->assertOk();

        $this->actingAs($customer, 'user-api')->getJson(self::CUSTOMER.'/'.$id, $headers)->assertOk()
            ->assertJsonCount(1, 'data.messages')->assertJsonPath('data.messages.0.body', 'We are checking this.')
            ->assertJsonMissingPath('data.history');
        $this->get(self::CUSTOMER.'/'.$id.'/attachments/'.$file->id, $headers)->assertNotFound();
        $this->patchJson(self::CUSTOMER.'/'.$id.'/status', ['status' => 2], $headers)->assertOk();
        $this->patchJson(self::CUSTOMER.'/'.$id.'/status', ['status' => 6], $headers)->assertOk();
        $this->patchJson(self::CUSTOMER.'/'.$id.'/status', ['status' => 2], $headers)->assertConflict();
        $this->postJson(self::CUSTOMER.'/'.$id.'/follow-ups', ['body' => 'I have more information.'], $headers)
            ->assertCreated()->assertJsonPath('data.parent_ticket_id', $id)->assertJsonPath('data.status', 1);
        $this->assertDatabaseHas('support_tickets', ['id' => $id, 'status' => SupportTicketStatus::CLOSED->value]);
    }

    public function test_staff_actions_require_permissions_in_addition_to_authentication(): void
    {
        $store = Tenant::factory()->create();
        $headers = $this->storeHeader($store);
        $this->getJson(self::CUSTOMER, $headers)->assertUnauthorized();
        $this->actingAs($this->staff($store, ['support-tickets.show']), 'tenant-api')
            ->postJson(self::STAFF.'/1/messages', ['body' => 'A reply'], $headers)->assertForbidden();
    }

    private function staff(Tenant $tenant, array $permissions = []): TenantAdmin
    {
        $role = TenantRole::query()->create([
            'tenant_id' => $tenant->id,
            'permission_type' => $permissions === [] ? TenantRole::PERMISSION_TYPE_ALL : TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);

        return TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
    }

    private function storeHeader(Tenant $tenant): array
    {
        return ['X-Tenant-ID' => (string) $tenant->id];
    }
}
