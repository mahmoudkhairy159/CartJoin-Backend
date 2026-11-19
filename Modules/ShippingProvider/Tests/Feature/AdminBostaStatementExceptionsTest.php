<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\ShippingProvider\App\Enums\BostaStatementReviewReason;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class AdminBostaStatementExceptionsTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/admin/v1/shipping-providers/bosta/statement-exceptions';

    public function test_admin_requires_dedicated_permission_and_explicit_query_scope(): void
    {
        $this->getJson(self::ENDPOINT.'?tenant_id=1')->assertUnauthorized();
        $this->actingAs($this->staff(['shipping-providers.show']), 'admin-api')
            ->getJson(self::ENDPOINT.'?tenant_id=1')->assertForbidden();

        $this->actingAs($this->staff(['shipping-providers.show-cod-statements']), 'admin-api')
            ->json('GET', self::ENDPOINT, ['tenant_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->getJson(self::ENDPOINT.'?tenant_id=1&per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->postJson(self::ENDPOINT.'?tenant_id=1')->assertMethodNotAllowed();
    }

    public function test_read_only_list_scopes_review_evidence_and_preserves_decimal_amounts_with_carrier_disabled(): void
    {
        config(['shippingprovider.bosta.enabled' => false]);
        Http::preventStrayRequests();
        $store = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $review = $this->review($store, 'STMT-SYNTHETIC');
        $this->review($other, 'FOREIGN-STATEMENT');

        $response = $this->actingAs($this->staff(['shipping-providers.show-cod-statements']), 'admin-api')
            ->getJson(self::ENDPOINT.'?tenant_id='.$store->id.'&per_page=1')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonPath('data.items.0.id', $review)
            ->assertJsonPath('data.items.0.statement_reference', 'STMT-SYNTHETIC')
            ->assertJsonPath('data.items.0.expected_amount', '45.50')
            ->assertJsonPath('data.items.0.transfer_amount', '40.20')
            ->assertJsonPath('data.items.0.variance_amount', '-5.30')
            ->assertJsonPath('data.items.0.reason', 'transfer_short')
            ->assertJsonMissingPath('data.items.0.submitted_by_id');

        self::assertStringNotContainsString('FOREIGN-STATEMENT', $response->getContent());
        $this->assertDatabaseCount('bosta_statement_reviews', 2);
        Http::assertNothingSent();
    }

    private function staff(array $permissions): Admin
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => $permissions]);

        return Admin::factory()->create(['role_id' => $role->id]);
    }

    private function review(Tenant $tenant, string $statement): int
    {
        $batch = DB::table('bosta_statement_batches')->insertGetId([
            'tenant_id' => $tenant->id,
            'binding_id' => 1,
            'version' => 2,
            'statement_reference' => $statement,
            'statement_key' => hash('sha256', $statement),
            'source_hash' => hash('sha256', 'body-'.$statement),
            'submitted_by_id' => 1,
            'created_at' => now(),
        ]);

        return DB::table('bosta_statement_reviews')->insertGetId([
            'tenant_id' => $tenant->id,
            'binding_id' => 1,
            'batch_id' => $batch,
            'booking_id' => 1,
            'tracking_number' => 'STMT-TRACKING',
            'currency' => 'EGP',
            'expected_amount' => '45.50',
            'transfer_amount' => '40.20',
            'variance_amount' => '-5.30',
            'reason' => BostaStatementReviewReason::TRANSFER_SHORT->value,
            'created_at' => now(),
        ]);
    }
}
