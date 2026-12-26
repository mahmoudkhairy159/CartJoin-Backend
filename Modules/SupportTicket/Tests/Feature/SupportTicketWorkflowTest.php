<?php

declare(strict_types=1);

namespace Modules\SupportTicket\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Exports\SupportTicketReportExport;
use Modules\SupportTicket\App\Jobs\ProcessSupportTicketQueue;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketMessage;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SupportTicketWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = '/api/user/v1/support-tickets';

    private const STAFF = '/api/tenant/v1/support-tickets';

    public function test_recovery_requires_consistent_order_evidence_and_backfills_only_open_routed_tickets(): void
    {
        $store = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $store->id]);
        $order = Order::factory()->create(['tenant_id' => $store->id, 'user_id' => $customer->id]);
        $legacy = ['subject' => 'Legacy delivery', 'creator_type' => User::class, 'creator_id' => $customer->id];
        $ticket = SupportTicket::create($legacy);
        $conflict = SupportTicket::create($legacy);
        $routed = SupportTicket::create(['tenant_id' => $store->id] + $legacy);
        $closed = SupportTicket::create(['tenant_id' => $store->id, 'status' => SupportTicketStatus::CLOSED] + $legacy);
        $link = ['linkable_type' => Order::class, 'linkable_id' => $order->id];
        $ticket->links()->create($link);
        $conflict->links()->create(['tenant_id' => $other->id] + $link);
        $this->artisan('support-tickets:recover-routing')->assertSuccessful();
        self::assertNull($ticket->fresh()->tenant_id);
        $this->artisan('support-tickets:recover-routing', ['--apply' => true])->assertSuccessful();
        self::assertSame($store->id, $ticket->fresh()->tenant_id);
        self::assertSame($store->id, $ticket->links()->firstOrFail()->tenant_id);
        self::assertSame($order->id, $ticket->fresh()->order_id);
        self::assertNull($conflict->fresh()->tenant_id);

        $this->artisan('support-tickets:backfill-sla')->assertSuccessful();
        self::assertNull($routed->fresh()->first_response_due_at);
        $this->artisan('support-tickets:backfill-sla', ['--apply' => true])->assertSuccessful();
        self::assertNotNull($routed->fresh()->first_response_due_at);
        self::assertNull($closed->fresh()->first_response_due_at);
        self::assertNull($conflict->fresh()->first_response_due_at);
    }

    public static function rejectedWrites(): array
    {
        return [
            'reply' => [SupportTicketMessage::class],
            'ticket' => [SupportTicket::class],
        ];
    }

    #[DataProvider('rejectedWrites')]
    public function test_a_rejected_reply_write_rolls_back_the_ticket_activity_and_outbox(string $model): void
    {
        $store = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $store->id]);
        $headers = $this->storeHeader($store);
        $id = $this->actingAs($customer, 'user-api')->postJson(self::CUSTOMER, [
            'subject' => 'Shipping', 'description' => 'Can you confirm delivery?',
        ], $headers)->assertCreated()->json('data.id');
        $ticket = SupportTicket::findOrFail($id);
        $activities = $ticket->activities()->count();
        $outbox = DB::table('support_ticket_outbox')->count();
        $events = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $events);
        try {
            $model::saving(static fn () => false);
            $this->actingAs($this->staff($store), 'tenant-api')
                ->postJson(self::STAFF.'/'.$id.'/messages', ['body' => 'Delivery confirmed.'], $headers)
                ->assertServerError();
        } finally {
            $model::setEventDispatcher($events);
        }
        self::assertSame($ticket->version, $ticket->fresh()->version);
        self::assertNull($ticket->fresh()->response);
        self::assertSame(0, $ticket->messages()->count());
        self::assertSame($activities, $ticket->activities()->count());
        $this->assertDatabaseCount('support_ticket_outbox', $outbox);
    }

    public function test_maintenance_rechecks_recipient_access_and_records_each_overdue_ticket_once(): void
    {
        $store = Tenant::factory()->create();
        $staff = $this->staff($store);
        $customer = User::factory()->create(['tenant_id' => $store->id]);
        $id = $this->actingAs($customer, 'user-api')->postJson(self::CUSTOMER, [
            'subject' => 'Late shipment', 'description' => 'I am still waiting.',
        ], $this->storeHeader($store))->assertCreated()->json('data.id');
        $this->assertDatabaseHas('support_ticket_outbox', ['recipient_id' => $staff->id, 'recipient_type' => TenantAdmin::class]);
        $staff->forceFill(['branch_access_restricted' => 1])->saveOrFail();
        $ticket = SupportTicket::findOrFail($id);
        $ticket->update(['first_response_due_at' => now()->subHour()]);
        $inbox = $this->mock(NotificationServiceInterface::class);
        $inbox->shouldReceive('storeSupportTicketInbox')->once()->with(
            $store->id, User::class, $customer->id, $id, 'created', \Mockery::type('array'),
        );
        app()->call([new ProcessSupportTicketQueue, 'handle']);
        app()->call([new ProcessSupportTicketQueue, 'handle']);

        self::assertNotNull($ticket->fresh()->first_response_breached_at);
        self::assertSame($ticket->version + 1, $ticket->fresh()->version);
        self::assertSame(0, DB::table('support_ticket_outbox')->whereNull('delivered_at')->count());
    }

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

    public function test_read_receipts_are_scoped_to_the_viewer_and_to_visible_messages(): void
    {
        $store = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $store->id]);
        $headers = $this->storeHeader($store);
        $id = $this->actingAs($customer, 'user-api')->postJson(self::CUSTOMER, [
            'subject' => 'Delivery support', 'description' => 'Where is my order?',
        ], $headers)->assertCreated()->json('data.id');
        $shopperTicket = self::CUSTOMER.'/'.$id;
        $staffTicket = self::STAFF.'/'.$id;
        $staff = $this->staff($store);

        $this->actingAs($staff, 'tenant-api');
        $first = $this->postJson($staffTicket.'/messages', ['body' => 'We are looking into it.'], $headers)
            ->assertCreated()->json('data.latest_message_id');
        $second = $this->postJson($staffTicket.'/messages', ['body' => 'The carrier confirmed dispatch.'], $headers)
            ->assertCreated()->json('data.latest_message_id');
        $internal = $this->postJson($staffTicket.'/messages', ['body' => 'Contact the carrier tomorrow.', 'visibility' => 2], $headers)
            ->assertCreated()->json('data.latest_message_id');
        $this->getJson($staffTicket, $headers)->assertOk()->assertJsonPath('data.unread', false);

        $this->actingAs($customer, 'user-api')->getJson($shopperTicket, $headers)->assertOk()
            ->assertJsonPath('data.unread', true)->assertJsonPath('data.latest_message_id', $second);
        $this->putJson($shopperTicket.'/read', [], $headers)->assertUnprocessable()->assertJsonValidationErrors(['last_message_id']);
        $this->putJson($shopperTicket.'/read', ['last_message_id' => $internal], $headers)->assertNotFound();
        $this->putJson($shopperTicket.'/read', ['last_message_id' => $first], $headers)->assertOk();
        $this->getJson(self::CUSTOMER, $headers)->assertOk()->assertJsonPath('data.data.0.unread', true);
        $this->putJson($shopperTicket.'/read', ['last_message_id' => $second], $headers)->assertOk();
        $this->putJson($shopperTicket.'/read', ['last_message_id' => $first], $headers)->assertOk();
        $this->getJson(self::CUSTOMER, $headers)->assertOk()->assertJsonPath('data.data.0.unread', false);

        $otherCustomer = User::factory()->create(['tenant_id' => $store->id]);
        $this->actingAs($otherCustomer, 'user-api')
            ->putJson($shopperTicket.'/read', ['last_message_id' => $second], $headers)->assertNotFound();
        $outsideStore = Tenant::factory()->create();
        $this->actingAs($this->staff($outsideStore), 'tenant-api')
            ->putJson($staffTicket.'/read', ['last_message_id' => $second], $this->storeHeader($outsideStore))
            ->assertNotFound();
        $this->actingAs($this->staff($store, ['support-tickets.update']), 'tenant-api')
            ->putJson($staffTicket.'/read', ['last_message_id' => $internal], $headers)->assertForbidden();

        $this->actingAs($this->staff($store, ['support-tickets.show']), 'tenant-api')
            ->getJson($staffTicket, $headers)->assertOk()
            ->assertJsonPath('data.unread', true)->assertJsonPath('data.latest_message_id', $internal);
        $this->putJson($staffTicket.'/read', ['last_message_id' => $internal], $headers)->assertOk();
        $this->getJson(self::STAFF, $headers)->assertOk()->assertJsonPath('data.data.0.unread', false);
    }

    public function test_queue_filters_respect_customer_and_staff_scope_and_date_bounds(): void
    {
        $store = Tenant::factory()->create();
        $headers = $this->storeHeader($store);
        $user = User::factory()->create(['tenant_id' => $store->id]);
        $staff = $this->staff($store);
        $this->travelTo(now()->setTime(15, 30));
        $ticket = [
            'creator_type' => User::class, 'creator_id' => $user->id, 'tenant_id' => $store->id,
            'subject' => 'Parcel status', 'description' => 'Tracking request',
            'topic' => 2, 'priority' => 2, 'status' => SupportTicketStatus::SUBMITTED,
        ];
        $first = SupportTicket::create($ticket);
        $other = User::factory()->create(['tenant_id' => $store->id]);
        SupportTicket::create(['creator_id' => $other->id] + $ticket);
        SupportTicket::create(['tenant_id' => Tenant::factory()->create()->id] + $ticket);

        $this->getJson(self::CUSTOMER.'?status[]=1', $headers)->assertUnauthorized();
        $this->actingAs($user, 'user-api');
        $this->getJson(self::CUSTOMER.'?search[]=x&status[]=1&topic=999&priority=999&order_id=no&sort_by[]=id&sort_direction=bad&page=0&perPage=-2', $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'status', 'topic', 'priority', 'orderId', 'sortBy', 'sortDirection', 'page', 'per_page']);
        $this->getJson(self::CUSTOMER.'?creatorId='.$other->id.'&assignedId[]=1&tenantId=999&topic=2', $headers)
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $first->id);

        $this->actingAs($staff, 'tenant-api');
        $this->getJson(self::STAFF.'?creatorType[]=x&assignedType=bad&unassigned=bad&sla_overdue[]=1&date_range[]=2026-01-03&date_range[]=2026-01-01', $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['creatorType', 'assignedType', 'unassigned', 'slaOverdue']);
        $this->getJson(self::STAFF.'?date_range[]=2026-01-03&date_range[]=2026-01-01', $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('dateRange.1');
        $query = http_build_query([
            'creator_type' => User::class, 'creator_id' => $user->id, 'unassigned' => 'yes', 'sla_overdue' => 'false',
            'date_range' => [today()->toDateString(), today()->toDateString()], 'perPage' => 200,
            'sort_by' => 'id', 'sort_direction' => 'ASC', 'tenant_id' => 999,
        ]);
        $this->getJson(self::STAFF.'?'.$query, $headers)->assertOk()->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $first->id);
    }

    public function test_admin_list_and_export_share_the_same_validated_filters(): void
    {
        Excel::fake();
        $this->freezeTime();
        $admin = Admin::factory()->superAdmin()->create();
        $this->actingAs($admin, 'admin-api');
        $url = '/api/admin/v1/support-tickets';
        foreach ([$url, $url.'/export'] as $path) {
            $this->getJson($path.'?tenant_id[]=1&reviewedBy=bad&unrouted[]=1&dateRange=bad')
                ->assertUnprocessable()->assertJsonValidationErrors(['tenantId', 'reviewedBy', 'unrouted', 'dateRange']);
            $this->getJson($path.'?tenantId=&tenant_id=7')->assertUnprocessable()->assertJsonValidationErrors('tenantId');
        }
        $store = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $store->id]);
        $ticket = [
            'creator_type' => User::class, 'creator_id' => $user->id, 'tenant_id' => $store->id,
            'assigned_type' => Admin::class, 'assigned_id' => $admin->id,
            'subject' => 'A ticket', 'description' => 'Account request',
            'topic' => 1, 'priority' => 2, 'status' => SupportTicketStatus::SUBMITTED,
        ];
        $first = SupportTicket::create($ticket);
        SupportTicket::create(['tenant_id' => Tenant::factory()->create()->id] + $ticket);
        $query = '?assignedType=admin&assignedId='.$admin->id.'&tenant_id='.$store->id;
        $this->getJson($url.$query)->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $first->id);
        $this->getJson($url.'/export'.$query)->assertOk();
        Excel::assertDownloaded('support_tickets_'.now()->format('Y_m_d_H_i_s').'.xlsx',
            fn (SupportTicketReportExport $export): bool => $export->query()->pluck('id')->all() === [$first->id]);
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
