<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Enums\VendorReturnRecommendation;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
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
     * One return spanning two vendors' lines.
     *
     * @return array{return: ReturnRequest, vendorA: Vendor, vendorB: Vendor, itemA: int, itemB: int}
     */
    private function makeMultiVendorReturn(): array
    {
        $vendorA = $this->createVendor();
        $vendorB = $this->createVendor();

        [$productA, $variantA] = $this->createProductWithVariant((int) $vendorA->id);
        [$productB, $variantB] = $this->createProductWithVariant((int) $vendorB->id);

        $order = $this->createDeliveredOrder();
        $items = $this->createOrderItems($order, [
            ['line_total' => '50.00', 'product_id' => (int) $productA->id, 'variant_id' => (int) $variantA->id],
            ['line_total' => '50.00', 'product_id' => (int) $productB->id, 'variant_id' => (int) $variantB->id],
        ]);

        $return = $this->returns->create(
            $order,
            $this->linePayload($items),
            (int) $order->user_id,
            $this->tenantId,
        );

        $lines = $return->items->keyBy('order_item_id');

        return [
            'return' => $return,
            'vendorA' => $vendorA,
            'vendorB' => $vendorB,
            'itemA' => (int) $lines[$items[0]->id]->id,
            'itemB' => (int) $lines[$items[1]->id]->id,
        ];
    }

    public function test_a_vendor_with_no_lines_on_the_return_gets_null_not_a_403(): void
    {
        $ctx = $this->makeMultiVendorReturn();
        $stranger = $this->createVendor();

        $this->assertNotNull(
            $this->returns->findForVendor((int) $ctx['vendorA']->id, $this->tenantId, (int) $ctx['return']->id)
        );
        // Null becomes a 404 at the controller — a 403 would confirm the row
        // exists, which is exactly the enumeration signal we withhold.
        $this->assertNull(
            $this->returns->findForVendor((int) $stranger->id, $this->tenantId, (int) $ctx['return']->id)
        );
    }

    public function test_the_same_vendor_in_a_different_tenant_workspace_sees_nothing(): void
    {
        $ctx = $this->makeMultiVendorReturn();

        $this->assertNull(
            $this->returns->findForVendor((int) $ctx['vendorA']->id, $this->tenantId + 999, (int) $ctx['return']->id)
        );
    }

    public function test_a_vendor_sees_only_its_own_lines_on_a_shared_return(): void
    {
        $ctx = $this->makeMultiVendorReturn();

        $found = $this->returns->findForVendor((int) $ctx['vendorA']->id, $this->tenantId, (int) $ctx['return']->id);

        $this->assertCount(1, $found->items);
        $this->assertSame($ctx['itemA'], (int) $found->items->first()->id);
    }

    public function test_inspection_writes_the_vendors_own_line(): void
    {
        $ctx = $this->makeMultiVendorReturn();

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
        $ctx = $this->makeMultiVendorReturn();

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
        $this->assertNull($ctx['return']->items->firstWhere('id', $ctx['itemB'])->fresh()->inspected_at);
    }

    /**
     * The heart of REQ-053-003: a vendor's verdict is advice for the tenant
     * admin, never an authority over the request.
     */
    public function test_inspection_never_moves_the_request_status(): void
    {
        $ctx = $this->makeMultiVendorReturn();

        $this->returns->recordVendorInspection(
            $ctx['return'],
            (int) $ctx['vendorA']->id,
            $this->tenantId,
            [['return_item_id' => $ctx['itemA'], 'vendor_recommendation' => VendorReturnRecommendation::APPROVE->value]],
        );

        $this->assertSame(ReturnStatus::PENDING, $ctx['return']->fresh()->status);
        // And no history row was written by the vendor path.
        $this->assertDatabaseCount('return_status_history', 1);
    }

    public function test_listing_is_scoped_to_returns_touching_the_vendors_lines(): void
    {
        $ctx = $this->makeMultiVendorReturn();
        $stranger = $this->createVendor();

        $this->assertSame(1, $this->returns->listForVendor((int) $ctx['vendorA']->id, $this->tenantId)->total());
        $this->assertSame(0, $this->returns->listForVendor((int) $stranger->id, $this->tenantId)->total());
    }
}
