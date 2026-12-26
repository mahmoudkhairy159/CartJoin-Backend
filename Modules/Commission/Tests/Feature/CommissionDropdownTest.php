<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Commission\App\Contracts\CommissionLedgerServiceInterface;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * `GET /api/admin/v1/commissions/list-dropdown`.
 *
 * The endpoint exists so the commission-adjustment form can offer a *scoped*
 * list of commissions instead of a free-text id box. Its whole point is the
 * scoping: `CreateCommissionAdjustmentAction::validate()` rejects a commission
 * whose tenant, vendor or currency differs from the adjustment's, and that
 * rejection arrives as a 422 under the literal `commission` key — which maps
 * onto no form control. So the tenant/vendor/currency filters are the
 * behaviour under test, not an optional extra.
 */
class CommissionDropdownTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Currency $currency;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'COMM_DD_A',
            'email' => 'comm-dd-a@example.test',
            'phone' => '+5300000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'COMM_DD_B',
            'email' => 'comm-dd-b@example.test',
            'phone' => '+5300000002',
            'is_active' => 1,
        ]);

        $this->currency = Currency::factory()->usd()->create();

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'comm_dd_admin',
            'email' => 'comm.dd@example.test',
            'phone' => '5300000003',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);
    }

    public function test_vendor_fee_lookups_are_batched_and_never_mix_stores_vendors_or_currencies(): void
    {
        $rows = collect(range(1, 6))->map(fn () => $this->makeCommission($this->tenantA->id, 7));
        $foreign = $this->makeCommission($this->tenantB->id, 7);
        $other = $this->makeCommission($this->tenantA->id, 8);
        $adjustment = [
            'tenant_id' => $this->tenantA->id, 'vendor_id' => 7,
            'order_item_commission_id' => $rows[0]->id, 'currency_id' => $this->currency->id, 'amount' => '-3.25',
        ];
        CommissionAdjustment::factory()->create($adjustment);
        CommissionAdjustment::factory()->create(['currency_id' => Currency::factory()->create()->id] + $adjustment);
        CommissionAdjustment::factory()->create([
            'order_item_commission_id' => $rows[1]->id, 'type' => CommissionAdjustmentType::REFUND,
        ] + $adjustment);
        $scope = CommissionLedgerScope::vendor($this->tenantA->id, 7);
        $service = app(CommissionLedgerServiceInterface::class);
        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            if (str_contains($query->sql, 'original_fee')) {
                $reads++;
            }
        });
        $listed = $service->commissions($scope, [])->getCollection()->keyBy('id');
        $this->assertSame(1, $reads);
        $this->assertCount(6, $listed);
        $this->assertFalse($listed->has($other->id));
        $this->assertFalse($listed->has($foreign->id));
        $this->assertSame('-3.25', $listed[$rows[0]->id]->fee_summary['manual_vendor_adjustments']);
        $this->assertFalse($listed[$rows[1]->id]->fee_summary['complete']);
        $this->assertNull($listed[$rows[1]->id]->fee_summary['net_after_adjustments']);
        $this->assertTrue($listed[$rows[2]->id]->fee_summary['complete']);
        $this->assertSame($listed[$rows[0]->id]->fee_summary, $service->find($scope, $rows[0]->id)->fee_summary);
        $this->assertNull($service->find($scope, $other->id));
        $this->assertNull($service->find($scope, $foreign->id));
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/commissions/list-dropdown')->assertUnauthorized();
    }

    public function test_invalid_ledger_and_dropdown_filters_return_field_errors(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api');
        foreach (['commissions', 'commissions/list-dropdown', 'commission-adjustments'] as $path) {
            $this->getJson('/api/admin/v1/'.$path.'?tenantId[]=4&search[]=7&per_page=abc')
                ->assertUnprocessable()->assertJsonPath('statusCode', 422)
                ->assertJsonValidationErrors(['tenantId', 'search', 'per_page']);
        }
        $this->getJson('/api/admin/v1/commissions?amountRange[]=a&amountRange[]=b')
            ->assertUnprocessable()->assertJsonValidationErrors(['amountRange.0', 'amountRange.1']);
        $this->getJson('/api/admin/v1/commission-adjustments?dateRange[]=2026-02-01')
            ->assertUnprocessable()->assertJsonValidationErrors('dateRange');
    }

    public function test_answers_the_standard_dropdown_envelope(): void
    {
        $this->makeCommission($this->tenantA->id, 7);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'data' => [['id', 'name']],
                    'pagination' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
                ],
            ]);
    }

    /** `#{id} · {order_number} · item #{order_item_id} · {amount} {code}`. */
    public function test_label_names_the_order_the_line_and_the_money(): void
    {
        $commission = $this->makeCommission($this->tenantA->id, 7, orderNumber: '001-202601-00042');

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown')
            ->assertOk();

        $label = $response->json('data.data.0.name');

        $this->assertStringContainsString('#'.$commission->id, $label);
        $this->assertStringContainsString('001-202601-00042', $label);
        $this->assertStringContainsString('item #'.$commission->order_item_id, $label);
        // Money is a string end to end — it must appear verbatim, not reformatted.
        $this->assertStringContainsString('10.00 USD', $label);
    }

    public function test_scopes_by_tenant_vendor_and_currency(): void
    {
        $wanted = $this->makeCommission($this->tenantA->id, 7);
        $otherTenant = $this->makeCommission($this->tenantB->id, 7);
        $otherVendor = $this->makeCommission($this->tenantA->id, 9);
        $otherCurrency = $this->makeCommission($this->tenantA->id, 7, currencyId: Currency::factory()->create()->id);

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson(sprintf(
                '/api/admin/v1/commissions/list-dropdown?tenantId=%d&vendorId=7&currencyId=%d',
                $this->tenantA->id,
                $this->currency->id,
            ))
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($otherTenant->id, $ids);
        $this->assertNotContains($otherVendor->id, $ids);
        $this->assertNotContains($otherCurrency->id, $ids);
    }

    /**
     * A bare number is an identifier and is matched **exactly**.
     *
     * The regression this pins: order numbers are shaped `001-202601-00042`, so
     * every one of them contains the digits `0`, `1`, `2` and `6`. ORing the id
     * equality with an unanchored `order_number LIKE '%1%'` made a search for
     * commission `1` return every commission placed in 2026 — a search that
     * widens the list instead of narrowing it.
     */
    public function test_search_matches_the_commission_id_exactly(): void
    {
        $wanted = $this->makeCommission($this->tenantA->id, 7, orderNumber: '001-202601-00001');
        $otherSuffix = str_pad($wanted->id.'2', 5, '0', STR_PAD_LEFT);
        $other = $this->makeCommission($this->tenantA->id, 7, orderNumber: '001-202601-'.$otherSuffix);

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown?search='.$wanted->id)
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        // The other order number contains the searched id inside its suffix.
        $this->assertNotContains($other->id, $ids);
    }

    /** The option label prints the id as `#91`, so that is what gets copied. */
    public function test_search_accepts_a_hash_prefixed_commission_id(): void
    {
        $wanted = $this->makeCommission($this->tenantA->id, 7);
        $other = $this->makeCommission($this->tenantA->id, 7);

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown?search=%23'.$wanted->id)
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_search_matches_the_order_item_id(): void
    {
        $wanted = $this->makeCommission($this->tenantA->id, 7);
        $other = $this->makeCommission($this->tenantA->id, 7);

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown?search='.$wanted->order_item_id)
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    /** A hyphenated term is an order number and keeps the substring match. */
    public function test_search_matches_a_partial_order_number(): void
    {
        $wanted = $this->makeCommission($this->tenantA->id, 7, orderNumber: '001-202601-00777');
        $other = $this->makeCommission($this->tenantA->id, 7, orderNumber: '002-202602-00888');

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown?search=202601-007')
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    /**
     * A purely numeric term still finds an order by its zero-padded final
     * segment — the part an operator reads off a document — because that match
     * is anchored to the separator rather than floating anywhere in the string.
     */
    public function test_search_matches_the_order_number(): void
    {
        $wanted = $this->makeCommission($this->tenantA->id, 7, orderNumber: '001-202601-00777');
        $other = $this->makeCommission($this->tenantA->id, 7, orderNumber: '001-202601-00888');

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown?search=00777')
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    /**
     * A search narrows within the scope; it can never reach past it. The filter
     * builds one nested `where(Closure)` group, so the search predicates are
     * ANDed with tenant/vendor/currency rather than ORed alongside them — an
     * unwrapped `orWhere` here would leak another tenant's ledger into a scoped
     * picker.
     */
    public function test_search_cannot_surface_a_commission_from_another_tenant(): void
    {
        $wanted = $this->makeCommission($this->tenantA->id, 7, orderNumber: '001-202601-00777');
        $foreign = $this->makeCommission($this->tenantB->id, 7, orderNumber: '001-202601-00777');

        $ids = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson(sprintf(
                '/api/admin/v1/commissions/list-dropdown?tenantId=%d&search=00777',
                $this->tenantA->id,
            ))
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($foreign->id, $ids);

        // Same again for an id search, which takes the other branch entirely.
        $idSearch = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson(sprintf(
                '/api/admin/v1/commissions/list-dropdown?tenantId=%d&search=%d',
                $this->tenantA->id,
                $foreign->id,
            ))
            ->assertOk()
            ->json('data.data.*.id');

        $this->assertNotContains($foreign->id, $idSearch);
    }

    /**
     * The literal segment must not be eaten by `commissions/{commission}` —
     * which would answer 404 "commission not found" instead.
     */
    public function test_the_literal_segment_wins_over_the_show_wildcard(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/commissions/list-dropdown')
            ->assertOk();
    }

    private int $sequence = 0;

    private function makeCommission(
        int $tenantId,
        int $vendorId,
        ?int $currencyId = null,
        ?string $orderNumber = null,
    ): OrderItemCommission {
        $this->sequence++;

        $order = Order::factory()->create([
            'tenant_id' => $tenantId,
            'user_id' => null,
            'currency_id' => $currencyId ?? $this->currency->id,
            'order_number' => $orderNumber ?? '001-202601-'.str_pad((string) $this->sequence, 5, '0', STR_PAD_LEFT),
        ]);

        return OrderItemCommission::factory()->create([
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId,
            'currency_id' => $currencyId ?? $this->currency->id,
            'order_id' => $order->id,
            'order_item_id' => 1000 + $this->sequence,
        ]);
    }
}
