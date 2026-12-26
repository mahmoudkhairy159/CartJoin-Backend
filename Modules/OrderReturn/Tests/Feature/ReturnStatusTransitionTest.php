<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\OrderReturn\App\Contracts\ReturnDetailReadInterface;
use Modules\OrderReturn\App\Contracts\ReturnIntakeRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnItemRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnRequestRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Exceptions\InvalidReturnStatusTransitionException;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\App\Models\ReturnReceipt;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use Modules\OrderReturn\App\Models\ReturnStatusHistory;
use Modules\OrderReturn\App\Repositories\ReturnIntakeRepository;
use Modules\OrderReturn\App\Repositories\ReturnItemRepository;
use Modules\OrderReturn\App\Repositories\ReturnRequestRepository;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * US2 / REQ-053-002 — the state machine and its audit trail.
 */
class ReturnStatusTransitionTest extends TestCase
{
    use BuildsReturnFixtures;
    use RefreshDatabase;

    private ReturnServiceInterface $returns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReturnFixtures();
        $this->returns = app(ReturnServiceInterface::class);
    }

    private function makePendingReturn(int $quantity = 1): ReturnRequest
    {
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $item = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => $quantity, 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ])[0];

        return $this->returns->create(
            $order,
            [['order_item_id' => (int) $item->id, 'quantity' => $quantity]],
            (int) $order->user_id,
            $this->tenantId,
        );
    }

    public function test_intake_bindings_and_eligibility_use_one_claim_query_for_the_whole_order(): void
    {
        self::assertInstanceOf(ReturnRequestRepository::class, app(ReturnRequestRepositoryInterface::class));
        self::assertInstanceOf(ReturnItemRepository::class, app(ReturnItemRepositoryInterface::class));
        self::assertInstanceOf(ReturnIntakeRepository::class, app(ReturnIntakeRepositoryInterface::class));
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $items = $this->createOrderItems($order, array_fill(0, 4, [
            'line_total' => '25.00', 'product_id' => $product->id, 'variant_id' => $variant->id,
        ]));
        $this->returns->create($order, $this->linePayload([$items[0]]), (int) $order->user_id, $this->tenantId);
        DB::enableQueryLog();
        try {
            $eligibility = $this->returns->checkEligibility($order, $this->linePayload($items), $this->tenantId);
            self::assertSame([0, 1, 1, 1], array_column($eligibility['lines'], 'returnable_quantity'));
            self::assertCount(1, array_filter(DB::getQueryLog(), fn ($entry) => str_contains($entry['query'], 'claimed_quantity')));
        } finally {
            DB::disableQueryLog();
        }
    }

    #[TestWith([ReturnReceipt::class])]
    #[TestWith([ReturnShipment::class])]
    #[TestWith([ReturnStatusHistory::class])]
    public function test_rejected_receipt_write_rolls_back_inspection_parcel_and_transition(string $model): void
    {
        $admin = $this->makeTenantAdmin();
        $return = $this->returns->approve($this->makePendingReturn(), $admin);
        $parcel = $this->returns->attachShipment($return, ['carrier' => 'Manual', 'tracking_number' => 'test-veto']);
        $line = [
            'return_item_id' => $return->items->sole()->id,
            'quantity_received' => 1,
            'condition' => ReturnItemCondition::GOOD->value,
        ];
        $veto = true;
        $model::saving(static function () use (&$veto): bool {
            return ! $veto;
        });
        $key = (string) Str::uuid();
        try {
            $this->returns->markReceived($return, [$line], $admin, $parcel->id, $key);
            self::fail('All receipt writes are required.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString(class_basename($model), $e->getMessage());
        }
        self::assertSame(ReturnStatus::APPROVED, $return->fresh()->status);
        self::assertNull($parcel->fresh()->received_at);
        self::assertSame(0, (int) $return->items()->sole()->quantity_received);
        self::assertSame(0, $return->receipts()->count());
        $veto = false;
        $received = $this->returns->markReceived($return, [$line], $admin, $parcel->id, $key);
        self::assertSame(ReturnStatus::RECEIVED, $received->status);
        self::assertSame(1, $received->receipts()->count());
    }

    public function test_return_lines_cannot_claim_or_receive_units_of_an_unrelated_order(): void
    {
        $admin = $this->makeTenantAdmin();
        $return = $this->returns->approve($this->makePendingReturn(), $admin);
        [$product, $variant] = $this->createProductWithVariant();
        $other = $this->createDeliveredOrder();
        [$otherLine] = $this->createOrderItems($other, [[
            'line_total' => '100.00', 'product_id' => $product->id, 'variant_id' => $variant->id,
        ]]);
        $item = $return->items->sole();
        $item->update(['order_item_id' => $otherLine->id, 'variant_id' => $otherLine->variant_id]);
        self::assertTrue($this->returns->checkEligibility($other, $this->linePayload([$otherLine]), $this->tenantId)['eligible']);

        try {
            $this->returns->markReceived($return, [[
                'return_item_id' => $item->id, 'quantity_received' => 1, 'condition' => ReturnItemCondition::GOOD->value,
            ]], $admin);
            self::fail('An unrelated order line cannot be received.');
        } catch (ModelNotFoundException) {
            self::assertSame(ReturnStatus::APPROVED, $return->fresh()->status);
            self::assertSame(0, $return->receipts()->count());
        }
    }

    public function test_tenant_notes_update_preserves_status_and_rejects_transition_fields(): void
    {
        $return = $this->makePendingReturn();
        $role = TenantRole::create(['tenant_id' => $this->tenantId, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $this->tenantId, 'role_id' => $role->id]), 'tenant-api');
        $url = "/api/tenant/v1/returns/{$return->id}";
        $this->getJson($url)->assertOk()
            ->assertJsonStructure(['data' => [
                'order_number', 'user_name', 'items' => [['product_name', 'sku', 'inspection_notes']],
                'shipments', 'receipts', 'status_history',
            ]]);
        $this->putJson($url, ['notes' => 'Waiting for parcel'])->assertOk()
            ->assertJsonPath('data.notes', 'Waiting for parcel')
            ->assertJsonStructure(['data' => ['items' => [['product_name', 'sku']], 'shipments', 'status_history']])
            ->assertJsonMissingPath('data.receipts');
        $this->putJson($url, ['notes' => 'Approved', 'status' => 'approved'])->assertUnprocessable();
        $return->refresh();
        self::assertSame('Waiting for parcel', $return->notes);
        self::assertSame(ReturnStatus::PENDING, $return->status);
    }

    public function test_customer_creation_and_detail_preserve_distinct_public_fields_and_ownership(): void
    {
        [$product, $variant] = $this->createProductWithVariant();
        $buyer = User::factory()->create(['tenant_id' => $this->tenantId]);
        $otherBuyer = User::factory()->create(['tenant_id' => $this->tenantId]);
        $order = $this->createDeliveredOrder(userId: (int) $buyer->id);
        $line = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'product_id' => $product->id, 'variant_id' => $variant->id],
        ])[0];
        $line->forceFill(['product_name' => 'Linen shirt'])->save();

        $this->actingAs($buyer, 'user-api')->withHeader('X-Tenant-Id', (string) $this->tenantId);
        $created = $this->postJson("/api/user/v1/orders/{$order->id}/returns", [
            'lines' => [['order_item_id' => $line->id, 'quantity' => 1]],
        ])->assertCreated()
            ->assertJsonStructure(['data' => ['items' => [['product_name']], 'shipments']])
            ->assertJsonPath('data.items.0.product_name', null)
            ->assertJsonMissingPath('data.status_history');

        $url = '/api/user/v1/returns/'.$created->json('data.id');
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.items.0.product_name', 'Linen shirt')
            ->assertJsonPath('data.shipments', [])
            ->assertJsonMissingPath('data.items.0.inspection_notes')
            ->assertJsonMissingPath('data.receipts')
            ->assertJsonMissingPath('data.notes')
            ->assertJsonMissingPath('data.status_history');
        $this->actingAs($otherBuyer, 'user-api')->getJson($url)->assertNotFound();
    }

    public function test_return_details_reject_a_foreign_store_before_loading_relations(): void
    {
        $return = $this->makePendingReturn()->withoutRelations();
        $return->tenant_id = $this->tenantId + 1;

        $this->expectException(ModelNotFoundException::class);
        app(ReturnDetailReadInterface::class)->tenantIntake($return);
    }

    public function test_return_details_reject_a_different_buyer_even_in_the_same_store(): void
    {
        $return = $this->makePendingReturn()->withoutRelations();

        $this->expectException(ModelNotFoundException::class);
        app(ReturnDetailReadInterface::class)->customerDetail($return, (int) $return->user_id + 1);
    }

    public function test_create_opens_a_pending_return_with_a_number_items_and_a_history_row(): void
    {
        $return = $this->makePendingReturn(2);

        $this->assertSame(ReturnStatus::PENDING, $return->status);
        $this->assertMatchesRegularExpression('/-RTN-\d{6}-\d{4}$/', $return->return_number);
        $this->assertCount(1, $return->items);
        $this->assertSame(2, (int) $return->items->first()->quantity_requested);

        $this->assertDatabaseHas('return_status_history', [
            'return_request_id' => $return->id,
            'from_status' => null,
            'to_status' => ReturnStatus::PENDING->value,
        ]);
    }

    public function test_create_on_an_ineligible_order_throws_with_the_verdict_attached(): void
    {
        $order = $this->createUndeliveredOrder();
        $item = $this->createOrderItems($order, [['line_total' => '100.00']])[0];

        try {
            $this->returns->create(
                $order,
                [['order_item_id' => (int) $item->id, 'quantity' => 1]],
                (int) $order->user_id,
                $this->tenantId,
            );
            $this->fail('Expected ReturnIneligibleException.');
        } catch (ReturnIneligibleException $e) {
            $this->assertContains('order_not_delivered', $e->eligibility['reasons']);
        }

        $this->assertDatabaseCount('return_requests', 0);
    }

    public function test_approve_records_the_actor_the_timestamp_and_a_history_row(): void
    {
        $return = $this->makePendingReturn();
        $admin = $this->makeTenantAdmin();

        $approved = $this->returns->approve($return, $admin, 'Looks fine.');

        $this->assertSame(ReturnStatus::APPROVED, $approved->status);
        $this->assertNotNull($approved->approved_at);
        $this->assertSame((int) $admin->id, (int) $approved->approved_by_id);
        $this->assertSame($admin->getMorphClass(), $approved->approved_by_type);

        $this->assertDatabaseHas('return_status_history', [
            'return_request_id' => $return->id,
            'from_status' => ReturnStatus::PENDING->value,
            'to_status' => ReturnStatus::APPROVED->value,
            'comment' => 'Looks fine.',
        ]);
    }

    public function test_reject_stores_the_reason_separately_from_the_customer_reason(): void
    {
        $return = $this->makePendingReturn();

        $rejected = $this->returns->reject($return, $this->makeTenantAdmin(), 'Outside policy.');

        $this->assertSame(ReturnStatus::REJECTED, $rejected->status);
        $this->assertSame('Outside policy.', $rejected->rejection_reason);
        $this->assertNotNull($rejected->rejected_at);
    }

    public function test_a_transition_the_table_does_not_contain_is_refused(): void
    {
        $return = $this->makePendingReturn();

        // pending → restocked is not an edge: goods cannot be shelved before
        // anyone has approved or inspected them.
        $this->expectException(InvalidReturnStatusTransitionException::class);
        $this->returns->transition($return, ReturnStatus::RESTOCKED, $this->makeTenantAdmin());
    }

    public function test_a_terminal_status_cannot_move_again(): void
    {
        $return = $this->makePendingReturn();
        $rejected = $this->returns->reject($return, $this->makeTenantAdmin(), 'No.');

        $this->assertTrue($rejected->status->isTerminal());

        $this->expectException(InvalidReturnStatusTransitionException::class);
        $this->returns->transition($rejected, ReturnStatus::APPROVED, $this->makeTenantAdmin());
    }

    public function test_mark_received_rejects_overreceipt_before_recording_inspection(): void
    {
        $return = $this->makePendingReturn(2);
        $admin = $this->makeTenantAdmin();
        $this->returns->approve($return, $admin);

        $itemId = (int) $return->items->first()->id;

        $payload = [[
            'return_item_id' => $itemId,
            'quantity_received' => 5,
            'condition' => ReturnItemCondition::GOOD->value,
            'restock' => true,
        ]];
        try {
            $this->returns->markReceived($return->fresh(), $payload, $admin);
            $this->fail('Expected the unaccounted quantity to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        $this->assertSame(ReturnStatus::APPROVED, $return->fresh()->status);
        $this->assertDatabaseCount('return_receipts', 0);
        $this->assertDatabaseHas('return_items', ['id' => $itemId, 'quantity_received' => 0]);
    }

    public function test_two_parcel_receipts_are_replay_safe_and_keep_only_good_units_for_restock(): void
    {
        $return = $this->makePendingReturn(2);
        $admin = $this->makeTenantAdmin();
        $return = $this->returns->approve($return, $admin);
        $first = $this->returns->attachShipment($return, ['carrier' => 'Manual', 'tracking_number' => 'parcel-one']);
        $second = $this->returns->attachShipment($return, ['carrier' => 'Manual', 'tracking_number' => 'parcel-two']);
        $itemId = (int) $return->items->first()->id;
        $request = (string) Str::uuid();
        $receivedLine = [
            'return_item_id' => $itemId,
            'quantity_received' => 1,
            'condition' => ReturnItemCondition::GOOD->value,
            'restock' => true,
        ];

        $partial = $this->returns->markReceived($return, [$receivedLine], $admin, (int) $first->id, $request, false);
        $this->returns->markReceived($return, [$receivedLine], $admin, (int) $first->id, $request, false);
        $this->assertSame(ReturnStatus::APPROVED, $partial->status);
        $this->assertNotNull($first->fresh()->received_at);
        $this->assertNull($second->fresh()->received_at);
        $this->assertDatabaseCount('return_receipts', 1);

        $receivedLine['condition'] = ReturnItemCondition::DAMAGED->value;
        $final = $this->returns->markReceived($return, [$receivedLine], $admin, (int) $second->id, (string) Str::uuid());
        $this->assertSame(ReturnStatus::RECEIVED, $final->status);
        $this->assertNotNull($second->fresh()->received_at);
        $this->assertDatabaseCount('return_receipts', 2);
        $this->assertDatabaseHas('return_items', ['id' => $itemId, 'quantity_received' => 2, 'quantity_to_restock' => 1]);
    }

    public function test_idle_approved_return_can_expire_and_release_its_units(): void
    {
        $return = $this->returns->approve($this->makePendingReturn(), $this->makeTenantAdmin());
        $return->update(['expires_at' => now()->subMinute()]);

        $this->returns->expire($return);

        $this->assertSame(ReturnStatus::EXPIRED, $return->fresh()->status);
        $this->assertTrue($this->returns->checkEligibility($return->order, [], $this->tenantId)['eligible']);
    }

    public function test_reviewed_missing_parcel_allows_finalizing_only_units_physically_received(): void
    {
        $actor = $this->makeTenantAdmin();
        $return = $this->returns->approve($this->makePendingReturn(2), $actor);
        $received = $this->returns->attachShipment($return, ['carrier' => 'Manual', 'tracking_number' => 'received-parcel']);
        $missing = $this->returns->attachShipment($return, ['carrier' => 'Manual', 'tracking_number' => 'missing-parcel']);
        $line = [
            'return_item_id' => (int) $return->items()->sole()->id,
            'quantity_received' => 1,
            'condition' => ReturnItemCondition::GOOD->value,
        ];
        $this->returns->markReceived($return, [$line], $actor, (int) $received->id, (string) Str::uuid(), false);
        $this->returns->closeMissingShipment($return, (int) $missing->id, $actor, 'Warehouse and carrier could not locate the parcel.');

        try {
            $this->returns->markReceived($return, [$line], $actor);
            $this->fail('A reviewed missing parcel cannot supply a received unit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shipment_id', $exception->errors());
        }
        $line['quantity_received'] = 0;
        $final = $this->returns->markReceived($return, [$line], $actor);

        $this->assertSame(ReturnStatus::RECEIVED, $final->status);
        $this->assertSame(1, $final->items()->sole()->quantity_received);
        $this->assertNull($missing->fresh()->received_at);
        $this->assertNotNull($missing->fresh()->missing_at);
        $this->assertSame((int) $actor->id, (int) $missing->fresh()->missing_by_id);
    }

    /**
     * The write-off shortcut: a received return where nothing qualifies for
     * restocking must still be refundable, so received → refunded is a real
     * edge rather than a hole in the machine.
     */
    public function test_received_can_go_straight_to_refunded_without_restocking(): void
    {
        $this->assertTrue(ReturnStatus::RECEIVED->canTransitionTo(ReturnStatus::REFUNDED));
        $this->assertTrue(ReturnStatus::RECEIVED->canTransitionTo(ReturnStatus::RESTOCKED));
        $this->assertTrue(ReturnStatus::RESTOCKED->canTransitionTo(ReturnStatus::REFUNDED));
    }

    public function test_every_transition_appends_exactly_one_history_row(): void
    {
        $return = $this->makePendingReturn();
        $admin = $this->makeTenantAdmin();

        $this->returns->approve($return, $admin);
        $this->returns->markReceived($return->fresh(), [[
            'return_item_id' => (int) $return->items->first()->id,
            'quantity_received' => 1,
            'condition' => ReturnItemCondition::GOOD->value,
        ]], $admin);

        // create (→pending), approve (→approved), markReceived (→received)
        $this->assertSame(3, ReturnStatusHistory::where('return_request_id', $return->id)->count());
    }
}
