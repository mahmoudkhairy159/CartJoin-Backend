<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Modules\Admin\App\Models\Admin;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

class AdminSettlementLinesTest extends TestCase
{
    use RefreshDatabase;

    private function statement(): Settlement
    {
        $vendor = Vendor::factory()->create();
        $vendor->translations()->updateOrCreate(['locale' => 'en'], ['name' => 'Statement Vendor']);

        return Settlement::factory()->create([
            'tenant_id' => Tenant::factory()->create()->id,
            'vendor_id' => $vendor->id,
            'currency_id' => Currency::factory()->create()->id,
            'gross_amount' => '10.30',
            'commission_amount' => '0.30',
            'net_amount' => '10.00',
            'carry_forward_amount' => '0.00',
        ]);
    }

    private function line(Settlement $statement, array $attributes = []): SettlementLine
    {
        return SettlementLine::create(array_merge([
            'tenant_id' => $statement->tenant_id,
            'vendor_id' => $statement->vendor_id,
            'currency_id' => $statement->currency_id,
            'settlement_id' => $statement->id,
            'source_type' => Order::class,
            'source_id' => 123,
            'source_event_key' => (string) str()->uuid(),
            'amount' => '0.10',
            'line_type' => SettlementLineType::SALE,
            'description' => 'Order sale',
            'effective_at' => '2026-10-01 10:00:00',
        ], $attributes));
    }

    private function signIn(array $permissions = ['settlements.show-all']): void
    {
        $this->actingAs(Admin::factory()->withPermissions($permissions)->create(), 'admin-api');
    }

    public function test_show_returns_totals_and_exact_summary_across_tenants(): void
    {
        app()->setLocale('en');
        $first = $this->statement();
        $second = $this->statement();
        $this->line($first);
        $this->line($first, ['amount' => '0.20']);
        $this->line($first, ['amount' => '-0.30', 'line_type' => SettlementLineType::COMMISSION]);
        $this->line($second, ['amount' => '99.99']);
        $this->signIn();

        $response = $this->getJson('/api/admin/v1/settlements/'.$first->id)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('statusCode', 200)
            ->assertJsonPath('data.vendor_name', 'Statement Vendor')
            ->assertJsonPath('data.currency_code', $first->currency->code)
            ->assertJsonPath('data.lines_count', 3)
            ->assertJsonCount(count(SettlementLineType::cases()), 'data.lines_summary')
            ->assertJsonPath('data.lines_summary.0.line_type', 1)
            ->assertJsonPath('data.lines_summary.0.amount', '0.30')
            ->assertJsonPath('data.lines_summary.1.amount', '-0.30')
            ->assertJsonPath('data.lines_summary.2.amount', '0.00');
        foreach (['gross_amount' => '10.30', 'commission_amount' => '0.30', 'net_amount' => '10.00', 'carry_forward_amount' => '0.00'] as $key => $value) {
            $response->assertJsonPath('data.'.$key, $value);
            $this->assertIsString($response->json('data.'.$key));
        }
        foreach ($response->json('data.lines_summary') as $entry) {
            $this->assertIsString($entry['amount']);
        }
        $this->getJson('/api/admin/v1/settlements/'.$second->id)->assertOk()
            ->assertJsonPath('data.lines_summary.0.amount', '99.99');
    }

    public function test_lines_paginate_filter_search_and_keep_parent_scope_and_order(): void
    {
        $statement = $this->statement();
        $late = $this->line($statement, ['effective_at' => '2026-10-02 10:00:00']);
        $first = $this->line($statement, ['description' => 'Needle sale']);
        $second = $this->line($statement);
        $this->line($statement, ['line_type' => SettlementLineType::COMMISSION, 'amount' => '-0.20']);
        $other = $this->statement();
        $this->line($other, ['description' => 'Needle other statement']);
        $this->signIn();
        $url = '/api/admin/v1/settlements/'.$statement->id.'/lines';

        $this->getJson($url.'?lineType=1&per_page=2')->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json->has(
                'data.pagination',
                fn (AssertableJson $pagination) => $pagination->whereAll([
                    'mode' => 'offset',
                    'per_page' => 2,
                    'current_page' => 1,
                    'last_page' => 2,
                    'total' => 3,
                    'from' => 1,
                    'to' => 2,
                    'next_cursor' => null,
                    'prev_cursor' => null,
                ]),
            )->etc())
            ->assertJsonPath('data.data.0.id', $first->id)
            ->assertJsonPath('data.data.1.id', $second->id)
            ->assertJsonPath('data.data.0.amount', '0.10')
            ->assertJsonPath('data.data.0.source_label', 'Order #123')
            ->assertJsonPath('data.data.0.source_type', Order::class)
            ->assertJsonPath('data.data.0.currency.code', $statement->currency->code);
        $this->getJson($url.'?lineType=1&per_page=2&page=2')->assertOk()
            ->assertJsonPath('data.data.0.id', $late->id);
        $this->getJson($url.'?lineType=1&search=Needle')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $first->id);
        // Query parameters cannot replace the parent selected by the URL.
        $this->getJson($url.'?settlementId='.$other->id)->assertOk()->assertJsonPath('data.pagination.total', 4);
        $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.per_page', 15);
        $this->getJson($url.'?per_page=500')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        $this->getJson($url.'?per_page=0')->assertOk()->assertJsonPath('data.pagination.per_page', 1);
    }

    public function test_finance_filters_reject_nested_values_and_preserve_supported_aliases(): void
    {
        $statement = $this->statement();
        $this->line($statement);
        $this->line($statement, ['line_type' => SettlementLineType::COMMISSION, 'amount' => '-0.20']);
        $this->signIn(['settlements.show-all', 'payouts.reconcile']);
        $url = '/api/admin/v1/settlements/'.$statement->id.'/lines';
        $this->getJson($url.'?line_type=1')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson($url.'?lineType[]=1&search[]=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['lineType', 'search']);
        $this->getJson('/api/admin/v1/settlements?periodFrom[]=x&currency_id[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['periodFrom', 'currencyId']);
        $this->getJson('/api/admin/v1/settlements?periodFrom=2026-12-15&period_to=2026-12-01')
            ->assertUnprocessable()->assertJsonValidationErrors('periodTo');
        $this->getJson('/api/admin/v1/payouts?dateRange[0][]=x&dateRange[1]=2026-11-15&amount_range[]=100')
            ->assertUnprocessable()->assertJsonValidationErrors(['dateRange.0', 'amountRange']);
    }

    public function test_morph_alias_has_a_readable_source_label(): void
    {
        $original = Relation::morphMap();
        try {
            Relation::morphMap(['order' => Order::class]);
            $statement = $this->statement();
            $this->line($statement, ['source_type' => 'order']);
            $this->signIn();
            $this->getJson('/api/admin/v1/settlements/'.$statement->id.'/lines')->assertOk()
                ->assertJsonPath('data.data.0.source_type', 'order')
                ->assertJsonPath('data.data.0.source_label', 'Order #123');
        } finally {
            Relation::morphMap($original, false);
        }
    }

    public function test_empty_statement_has_zero_summary_and_empty_page(): void
    {
        $statement = $this->statement();
        $this->signIn();
        $this->getJson('/api/admin/v1/settlements/'.$statement->id)->assertOk()
            ->assertJsonPath('data.lines_count', 0)
            ->assertJsonPath('data.lines_summary.0.amount', '0.00');
        $this->getJson('/api/admin/v1/settlements/'.$statement->id.'/lines')->assertOk()
            ->assertJsonPath('data.data', [])
            ->assertJsonPath('data.pagination.total', 0)
            ->assertJsonPath('data.pagination.from', null)
            ->assertJsonPath('data.pagination.to', null);
    }

    public function test_both_endpoints_require_authentication(): void
    {
        foreach (['', '/lines'] as $suffix) {
            $this->getJson('/api/admin/v1/settlements/999999'.$suffix)->assertUnauthorized();
        }
    }

    public function test_both_endpoints_require_the_exact_permission(): void
    {
        $this->signIn(['payouts.reconcile']);
        foreach (['', '/lines'] as $suffix) {
            $this->getJson('/api/admin/v1/settlements/999999'.$suffix)->assertForbidden();
        }
    }

    public function test_unknown_and_non_numeric_settlement_ids_return_404(): void
    {
        $this->signIn();
        foreach (['999999', 'not-a-number'] as $id) {
            foreach (['', '/lines'] as $suffix) {
                $this->getJson('/api/admin/v1/settlements/'.$id.$suffix)->assertNotFound();
            }
        }
    }
}
