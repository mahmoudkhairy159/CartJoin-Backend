<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Enums\VendorReturnRecommendation;
use Modules\OrderReturn\App\Http\Requests\Vendor\OrderReturn\ListVendorReturnsRequest;
use Modules\OrderReturn\App\Http\Resources\Vendor\OrderReturn\ReturnRequestResource;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * US3 / REQ-053-003 — vendor scoping and the advisory-only inspection.
 */
class VendorReturnScopingTest extends TestCase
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

    /**
     * A seller return whose product has since changed catalog ownership.
     *
     * @return array{return: ReturnRequest, vendorA: Vendor, vendorB: Vendor, itemA: int, itemB: int}
     */
    private function makeReturnsAfterCatalogOwnershipChange(): array
    {
        $vendorA = $this->createVendor();
        $vendorB = $this->createVendor();

        [$productA, $variantA] = $this->createProductWithVariant((int) $vendorA->id);
        [$productB, $variantB] = $this->createProductWithVariant((int) $vendorB->id);

        foreach ([$vendorA, $vendorB] as $vendor) {
            DB::table('tenant_vendors')->insert([
                'tenant_id' => $this->tenantId, 'vendor_id' => $vendor->id,
                'status' => TenantVendorStatus::APPROVED->value,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $order = $this->createDeliveredOrder(vendorId: (int) $vendorA->id);
        $items = $this->createOrderItems($order, [
            ['line_total' => '50.00', 'product_id' => (int) $productA->id, 'variant_id' => (int) $variantA->id],
        ]);

        $return = $this->returns->create(
            $order,
            $this->linePayload($items),
            (int) $order->user_id,
            $this->tenantId,
        );

        $lines = $return->items->keyBy('order_item_id');
        $otherOrder = $this->createDeliveredOrder(vendorId: (int) $vendorB->id);
        $otherItems = $this->createOrderItems($otherOrder, [
            ['line_total' => '50.00', 'product_id' => (int) $productB->id, 'variant_id' => (int) $variantB->id],
        ]);
        $otherReturn = $this->returns->create($otherOrder, $this->linePayload($otherItems),
            (int) $otherOrder->user_id, $this->tenantId);
        DB::table('products')->where('id', $productA->id)->update(['vendor_id' => $vendorB->id]);

        return [
            'return' => $return,
            'vendorA' => $vendorA,
            'vendorB' => $vendorB,
            'itemA' => (int) $lines[$items[0]->id]->id,
            'itemB' => (int) $otherReturn->items->first()->id,
        ];
    }

    public function test_a_vendor_with_no_lines_on_the_return_gets_null_not_a_403(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();
        $stranger = $this->createVendor();

        $this->assertNotNull(
            $this->returns->findForVendor((int) $ctx['vendorA']->id, $this->tenantId, (int) $ctx['return']->id)
        );
        // Null becomes a 404 at the controller — a 403 would confirm the row
        // exists, which is exactly the enumeration signal we withhold.
        $this->assertNull(
            $this->returns->findForVendor((int) $stranger->id, $this->tenantId, (int) $ctx['return']->id)
        );
        $this->assertNull(
            $this->returns->findForVendor((int) $ctx['vendorB']->id, $this->tenantId, (int) $ctx['return']->id)
        );
    }

    public function test_the_same_vendor_in_a_different_tenant_workspace_sees_nothing(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();

        $this->assertNull(
            $this->returns->findForVendor((int) $ctx['vendorA']->id, $this->tenantId + 999, (int) $ctx['return']->id)
        );
    }

    public function test_the_original_seller_sees_its_return_line_after_catalog_ownership_changes(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();

        $found = $this->returns->findForVendor((int) $ctx['vendorA']->id, $this->tenantId, (int) $ctx['return']->id);

        $this->assertCount(1, $found->items);
        $this->assertSame($ctx['itemA'], (int) $found->items->first()->id);
    }

    public function test_replacement_reference_must_belong_to_the_same_frozen_seller(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();
        $return = $ctx['return'];
        $replacement = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $ctx['vendorB']->id,
            'user_id' => $return->user_id,
            'replacement_for_return_id' => $return->id,
        ]);
        $return->forceFill(['exchange_order_id' => $replacement->id])->save();
        $get = fn () => $this->returns->findForVendor((int) $ctx['vendorA']->id, $this->tenantId, (int) $return->id);

        $foreign = ReturnRequestResource::make($get())->resolve();
        $this->assertNull($foreign['replacement_order']);

        DB::table('orders')->where('id', $replacement->id)->update(['vendor_id' => $ctx['vendorA']->id]);
        $visible = ReturnRequestResource::make($get())->resolve()['replacement_order']->resolve();
        $this->assertSame($replacement->id, $visible['id']);
        $this->assertSame($replacement->order_number, $visible['order_number']);
        $this->assertArrayNotHasKey('invoice_id', $visible);
        $this->assertArrayNotHasKey('user_id', $visible);
    }

    public function test_inspection_writes_the_vendors_own_line(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();

        $this->returns->recordVendorInspection(
            $ctx['return'],
            (int) $ctx['vendorA']->id,
            $this->tenantId,
            [[
                'return_item_id' => $ctx['itemA'],
                'condition' => ReturnItemCondition::DAMAGED->value,
                'restock' => false,
                'vendor_recommendation' => VendorReturnRecommendation::REJECT->value,
                'inspection_notes' => 'Screen cracked.',
            ]],
        );

        $this->assertDatabaseHas('return_items', [
            'id' => $ctx['itemA'],
            'condition' => ReturnItemCondition::DAMAGED->value,
            'restock' => false,
            'vendor_recommendation' => VendorReturnRecommendation::REJECT->value,
            'inspection_notes' => 'Screen cracked.',
        ]);
    }

    public function test_a_vendor_cannot_write_a_competitors_line(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();

        $this->returns->recordVendorInspection(
            $ctx['return'],
            (int) $ctx['vendorA']->id,
            $this->tenantId,
            [[
                'return_item_id' => $ctx['itemB'],
                'condition' => ReturnItemCondition::UNUSABLE->value,
                'inspection_notes' => 'Should not land.',
            ]],
        );

        // Silently skipped, not errored — same anti-enumeration posture.
        $this->assertDatabaseMissing('return_items', [
            'id' => $ctx['itemB'],
            'inspection_notes' => 'Should not land.',
        ]);
        $this->assertDatabaseHas('return_items', ['id' => $ctx['itemB'], 'inspected_at' => null]);
    }

    /**
     * The heart of REQ-053-003: a vendor's verdict is advice for the tenant
     * admin, never an authority over the request.
     */
    public function test_inspection_never_moves_the_request_status(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();

        $this->returns->recordVendorInspection(
            $ctx['return'],
            (int) $ctx['vendorA']->id,
            $this->tenantId,
            [['return_item_id' => $ctx['itemA'], 'vendor_recommendation' => VendorReturnRecommendation::APPROVE->value]],
        );

        $this->assertSame(ReturnStatus::PENDING, $ctx['return']->fresh()->status);
        $this->assertSame(1, $ctx['return']->statusHistory()->count());
    }

    public function test_vendor_return_filters_limit_fields_and_validate_date_order(): void
    {
        $request = new ListVendorReturnsRequest;
        $validate = static fn (array $values) => Validator::make($values, $request->rules())->after($request->after());
        $filters = ['orderId' => '42', 'dateRange' => ['2026-04-06 12:00:00', '2026-04-06']];
        self::assertSame($filters, $validate($filters + ['userId' => 8, 'refundMethod' => 2])->validated());
        self::assertTrue($validate(['dateRange' => ['2026-04-07', '2026-04-06']])->errors()->has('dateRange.1'));
        $invalid = $validate(['search' => ['bad'], 'status' => 'wrong', 'orderId' => 0, 'per_page' => -1]);
        self::assertTrue($invalid->errors()->has(['search', 'status', 'orderId', 'per_page']));
    }

    public function test_vendor_return_search_only_matches_visible_references(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();
        $return = $ctx['return'];
        DB::table('users')->where('id', $return->user_id)->update([
            'name' => 'PrivateBuyer', 'email' => 'private@example.test', 'phone' => '+201012345678',
        ]);
        DB::table('return_requests')->where('id', $return->id)->update([
            'reason' => 'HiddenReason', 'notes' => 'ConfidentialNotes',
        ]);
        $list = fn (array $filters) => $this->returns
            ->listForVendor((int) $ctx['vendorA']->id, $this->tenantId, $filters)->pluck('id')->all();

        foreach (['PrivateBuyer', 'private@example.test', '201012345678', 'HiddenReason', 'ConfidentialNotes'] as $term) {
            self::assertSame([], $list(['search' => $term]), $term);
        }
        self::assertSame([$return->id], $list(['search' => $return->return_number, 'status' => $return->status->value]));
        self::assertSame([$return->id], $list(['search' => $return->order->order_number, 'orderId' => $return->order_id]));
        self::assertSame([], $list(['orderId' => $return->order_id + 100]));
        $day = $return->created_at->toDateString();
        self::assertSame([$return->id], $list(['dateRange' => [$day, $day]]));
        self::assertSame([], $list(['dateRange' => ['2000-01-01', '2000-01-01']]));
        self::assertSame([$return->id], $list(['userId' => 999999, 'refundMethod' => 999999]));
        self::assertSame([$return->id], $this->returns->listForTenant($this->tenantId, ['search' => 'HiddenReason'])->pluck('id')->all());
    }

    public function test_listing_is_scoped_to_returns_touching_the_vendors_lines(): void
    {
        $ctx = $this->makeReturnsAfterCatalogOwnershipChange();
        $stranger = $this->createVendor();

        $this->assertSame(1, $this->returns->listForVendor((int) $ctx['vendorA']->id, $this->tenantId)->total());
        $this->assertSame(0, $this->returns->listForVendor((int) $stranger->id, $this->tenantId)->total());
    }
}
