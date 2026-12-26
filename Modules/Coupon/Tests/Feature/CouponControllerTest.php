<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\CouponRedemption;

/**
 * REQ-042-001 / REQ-042-007 / REQ-042-008 — CRUD across the Admin and Tenant
 * surfaces, auth gates, validation, and per-tenant code uniqueness.
 */
class CouponControllerTest extends CouponTestCase
{
    // ─── Tenant CRUD ─────────────────────────────────────────────────────

    public function test_tenant_can_create_a_coupon_scoped_to_its_own_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload())
            ->assertCreated();

        $this->assertDatabaseHas('coupons', [
            'tenant_id' => $this->tenantA->id,
            'code' => 'SAVE10',
        ]);
    }

    /**
     * REQ-042-001 acceptance, half one: the same code is allowed on a
     * different tenant.
     */
    public function test_the_same_code_is_allowed_across_different_tenants(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload())
            ->assertCreated();

        $this->actingAs($this->tenantAdminB, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload())
            ->assertCreated();

        $this->assertDatabaseHas('coupons', ['tenant_id' => $this->tenantA->id, 'code' => 'SAVE10']);
        $this->assertDatabaseHas('coupons', ['tenant_id' => $this->tenantB->id, 'code' => 'SAVE10']);
    }

    /**
     * REQ-042-001 acceptance, half two: a duplicate within one tenant is
     * rejected.
     */
    public function test_a_duplicate_code_within_the_same_tenant_is_rejected(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload())
            ->assertCreated();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload())
            ->assertStatus(422)
            ->assertJsonPath('statusCode', 422);
    }

    /**
     * Codes are canonicalised, so `save10` cannot sneak past the uniqueness
     * check that `SAVE10` already occupies.
     */
    public function test_code_uniqueness_is_case_insensitive(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload())
            ->assertCreated();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload(['code' => 'save10']))
            ->assertStatus(422);
    }

    public function test_tenant_cannot_set_tenant_id_from_the_request_body(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload(['tenant_id' => $this->tenantB->id]))
            ->assertCreated();

        // The body value was ignored; the coupon belongs to the authenticated tenant.
        $this->assertDatabaseHas('coupons', ['code' => 'SAVE10', 'tenant_id' => $this->tenantA->id]);
        $this->assertDatabaseMissing('coupons', ['code' => 'SAVE10', 'tenant_id' => $this->tenantB->id]);
    }

    public function test_tenant_index_lists_only_its_own_coupons(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'AAA1']);
        $this->makeCoupon($this->tenantB->id, ['code' => 'BBB1']);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/coupons')
            ->assertOk();

        $codes = array_column($response->json('data.data'), 'code');

        $this->assertContains('AAA1', $codes);
        $this->assertNotContains('BBB1', $codes);
    }

    public function test_tenant_show_returns_its_own_coupon(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/coupons/'.$coupon->id)
            ->assertOk()
            ->assertJsonPath('data.id', $coupon->id);
    }

    /**
     * Cross-tenant access is 404, never 403, so a tenant cannot learn that a
     * coupon id exists elsewhere (constitution Principle I).
     */
    public function test_cross_tenant_show_returns_404_not_403(): void
    {
        $couponB = $this->makeCoupon($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/coupons/'.$couponB->id)
            ->assertNotFound();
    }

    public function test_cross_tenant_update_returns_404(): void
    {
        $couponB = $this->makeCoupon($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/coupons/'.$couponB->id, ['value' => 25])
            ->assertNotFound();
    }

    public function test_tenant_can_update_its_own_coupon(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/coupons/'.$coupon->id, ['value' => 25])
            ->assertOk();

        $this->assertSame('25.00', (string) $coupon->refresh()->value);
    }

    public function test_tenant_can_delete_an_unredeemed_coupon(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/coupons/'.$coupon->id)
            ->assertOk();

        $this->assertDatabaseMissing('coupons', ['id' => $coupon->id]);
    }

    /**
     * A redeemed coupon is financial history — deleting it would orphan the
     * redemption records Commission and Refund read.
     */
    public function test_deleting_a_redeemed_coupon_is_refused(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);

        CouponRedemption::create([
            'coupon_id' => $coupon->id,
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->customerA->id,
            'discount_amount' => '5.00',
            'status' => CouponRedemptionStatus::CONFIRMED->value,
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/coupons/'.$coupon->id)
            ->assertStatus(422);

        $this->assertDatabaseHas('coupons', ['id' => $coupon->id]);
    }

    public function test_tenant_history_batches_customer_names_and_excludes_other_tenants(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);
        foreach ([$this->tenantA, $this->tenantA, $this->tenantB] as $tenant) {
            CouponRedemption::create([
                'coupon_id' => $coupon->id,
                'tenant_id' => $tenant->id,
                'user_id' => $this->customerA->id,
                'discount_amount' => '5.00',
                'status' => CouponRedemptionStatus::CONFIRMED->value,
            ]);
        }

        $service = app(CouponServiceInterface::class);
        DB::enableQueryLog();
        try {
            $page = $service->getTenantRedemptions($this->tenantA->id, $coupon->id);
            self::assertSame(2, $page->total());
            foreach ($page as $row) {
                self::assertTrue($row->relationLoaded('user'));
                self::assertTrue($row->relationLoaded('order'));
                self::assertTrue($row->relationLoaded('currency'));
                self::assertSame($this->customerA->name, $row->user->name);
                self::assertArrayNotHasKey('email', $row->user->getAttributes());
            }
            self::assertCount(1, array_filter(DB::getQueryLog(), static fn ($entry) => preg_match('/from \W?users\b/i', $entry['query'])));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_management_routes_reject_malformed_coupon_ids_before_validation(): void
    {
        foreach (['tenant' => $this->tenantAdminA, 'admin' => $this->platformAdmin] as $guard => $actor) {
            $this->actingAs($actor, $guard.'-api');
            $url = '/api/'.$guard.'/v1/coupons/bad-id';
            $this->getJson($url)->assertNotFound();
            $this->putJson($url, [])->assertNotFound();
            $this->deleteJson($url)->assertNotFound();
        }
    }

    public function test_redemption_queries_validate_ranges_and_ids_after_authentication_and_ownership(): void
    {
        $this->travelTo(now()->setTime(13, 10));
        $coupon = $this->makeCoupon($this->tenantA->id);
        $other = $this->makeCoupon($this->tenantB->id);
        foreach (['confirmed', 'released'] as $status) {
            CouponRedemption::create([
                'coupon_id' => $coupon->id, 'tenant_id' => $this->tenantA->id,
                'user_id' => $this->customerA->id, 'discount_amount' => '5.00', 'status' => $status,
            ]);
        }
        $invalid = '?page=0&per_page[]=1&search[]=all&user_id=0&orderId[]=1&invoiceId=bad&status=other&dateRange=no&amount_range[]=x';
        $base = '/api/tenant/v1/coupons/';
        $this->getJson($base.$coupon->id.'/redemptions'.$invalid)->assertUnauthorized();
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $this->getJson($base.$other->id.'/redemptions'.$invalid, ['Accept-Language' => 'ar'])->assertNotFound();
        $this->getJson($base.'not-a-number/redemptions'.$invalid)->assertNotFound();
        foreach (['tenant' => $this->tenantAdminA, 'admin' => $this->platformAdmin] as $guard => $actor) {
            $this->actingAs($actor, $guard.'-api');
            $url = '/api/'.$guard.'/v1/coupons/'.$coupon->id.'/redemptions';
            $this->getJson('/api/'.$guard.'/v1/coupons/9999/redemptions'.$invalid)->assertNotFound();
            $this->getJson($url.$invalid)->assertUnprocessable()->assertJsonValidationErrors([
                'page', 'per_page', 'search', 'userId', 'orderId', 'invoiceId', 'status', 'dateRange', 'amountRange',
            ]);
            $this->getJson($url.'?amountRange[]=8&amountRange[]=2')->assertUnprocessable()->assertJsonValidationErrors('amountRange.1');
            $this->getJson($url.'?dateRange[]=2026-03-19&dateRange[]=2026-01-10')->assertUnprocessable()->assertJsonValidationErrors('dateRange.1');
            $this->getJson($url.'?user_id='.$this->customerA->id.'&status=confirmed')->assertOk()->assertJsonCount(1, 'data.data');
            $this->getJson($url.'?amount_range[]=4.99&amount_range[]=5.00')->assertOk()->assertJsonCount(2, 'data.data');
            $query = http_build_query([
                'perPage' => 101, 'user_id' => $this->customerA->id, 'amount_range' => ['4.99', '5.00'],
                'date_range' => [today()->toDateString(), today()->toDateString()], 'status' => 'confirmed',
            ]);
            $this->getJson($url.'?'.$query)->assertOk()->assertJsonPath('data.pagination.per_page', 100)
                ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.status', 'confirmed');
        }
    }

    public function test_tenant_can_read_its_coupon_redemption_history(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);

        CouponRedemption::create([
            'coupon_id' => $coupon->id,
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->customerA->id,
            'discount_amount' => '5.00',
            'status' => CouponRedemptionStatus::CONFIRMED->value,
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/coupons/'.$coupon->id.'/redemptions')
            ->assertOk()
            ->assertJsonPath('data.data.0.status', CouponRedemptionStatus::CONFIRMED->value);
    }

    // ─── Admin CRUD ──────────────────────────────────────────────────────

    public function test_admin_index_lists_coupons_across_tenants(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'AAA2']);
        $this->makeCoupon($this->tenantB->id, ['code' => 'BBB2']);

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/coupons')
            ->assertOk();

        $codes = array_column($response->json('data.data'), 'code');

        $this->assertContains('AAA2', $codes);
        $this->assertContains('BBB2', $codes);
    }

    /**
     * The admin guard is unscoped, so tenant_id IS body-sourced here — the
     * sanctioned exception in contracts/api-contracts.md.
     */
    public function test_admin_can_create_a_coupon_for_any_tenant(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/coupons', $this->couponPayload(['tenant_id' => $this->tenantB->id]))
            ->assertCreated();

        $this->assertDatabaseHas('coupons', ['tenant_id' => $this->tenantB->id, 'code' => 'SAVE10']);
    }

    public function test_admin_show_returns_404_for_a_missing_coupon(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/coupons/999999')
            ->assertNotFound();
    }

    public function test_admin_cannot_move_a_coupon_to_another_tenant(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'OWNED']);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson('/api/admin/v1/coupons/'.$coupon->id, ['tenant_id' => $this->tenantB->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tenant_id');

        $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'tenant_id' => $this->tenantA->id]);
    }

    public function test_sparse_updates_validate_against_the_coupon_persisted_terms(): void
    {
        $fixed = $this->makeCoupon($this->tenantA->id, ['code' => 'FIXED', 'type' => CouponType::FIXED->value, 'value' => '120.00']);
        $percent = $this->makeCoupon($this->tenantA->id, ['code' => 'PERCENT', 'type' => CouponType::PERCENTAGE->value,
            'value' => '10.00', 'starts_at' => now()->addDay()]);
        $this->actingAs($this->platformAdmin, 'admin-api');

        $this->putJson('/api/admin/v1/coupons/'.$fixed->id, ['type' => CouponType::PERCENTAGE->value])
            ->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->putJson('/api/admin/v1/coupons/'.$percent->id, ['value' => '120.00'])
            ->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->putJson('/api/admin/v1/coupons/'.$percent->id, ['ends_at' => now()->toDateTimeString()])
            ->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    }

    // ─── Auth ────────────────────────────────────────────────────────────

    public function test_tenant_index_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/coupons')->assertUnauthorized();
    }

    public function test_admin_index_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/coupons')->assertUnauthorized();
    }

    public function test_tenant_store_requires_authentication(): void
    {
        $this->postJson('/api/tenant/v1/coupons', $this->couponPayload())->assertUnauthorized();
    }

    // ─── Validation ──────────────────────────────────────────────────────

    public function test_store_rejects_an_unknown_discount_type(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload(['type' => 'buy_one_get_one']))
            ->assertStatus(422)
            ->assertJsonStructure(['errors', 'message', 'statusCode']);
    }

    public function test_store_rejects_a_percentage_value_above_100(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload([
                'type' => CouponType::PERCENTAGE->value,
                'value' => 150,
            ]))
            ->assertStatus(422);
    }

    public function test_store_rejects_an_end_date_before_the_start_date(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload([
                'starts_at' => now()->addDay()->toDateTimeString(),
                'ends_at' => now()->toDateTimeString(),
            ]))
            ->assertStatus(422);
    }

    public function test_store_rejects_a_missing_translation(): void
    {
        $payload = $this->couponPayload();
        unset($payload['en']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $payload)
            ->assertStatus(422);
    }

    // ─── Export ──────────────────────────────────────────────────────────

    public function test_tenant_can_export_its_coupons(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'EXPORT1']);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->get('/api/tenant/v1/coupons/export');

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type'),
        );
    }

    /**
     * The export route must be matched before `/{id}`, otherwise 'export' is
     * captured as a coupon id and returns 404.
     */
    public function test_the_export_route_is_not_captured_as_a_coupon_id(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'EXPORT2']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->get('/api/tenant/v1/coupons/export')
            ->assertOk();
    }

    public function test_exporting_with_no_matching_coupons_returns_a_message_not_a_file(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/coupons/export')
            ->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    /**
     * A tenant admin cannot widen their export to another tenant by passing
     * tenantId — the controller stamps its own scope over any query value.
     */
    public function test_a_tenant_cannot_export_another_tenants_coupons(): void
    {
        $this->makeCoupon($this->tenantB->id, ['code' => 'BONLY']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/coupons/export?tenantId='.$this->tenantB->id)
            ->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    public function test_export_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/coupons/export')->assertUnauthorized();
    }
}
