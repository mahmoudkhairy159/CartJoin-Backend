<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Models\Coupon;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;

class CouponBatchTest extends CouponTestCase
{
    private const URL = '/api/tenant/v1/coupons/batches';

    public function test_tenant_list_pagination_is_validated_after_authentication(): void
    {
        $url = self::URL;
        $bad = $url.'?page[]=1&per_page=0';
        $this->getJson($bad)->assertUnauthorized();
        $this->actingAs($this->tenantAdminA, 'tenant-api')->getJson($bad)
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($url.'?page=1&perPage=20')->assertOk()->assertJsonPath('data.pagination.per_page', 20);
    }

    public function test_batch_creation_retries_and_exports_the_same_codes(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $payload = $this->batchPayload(['tenant_id' => $this->tenantB->id]);
        $batch = $this->postJson(self::URL, $payload)->assertCreated()
            ->assertJsonPath('data.quantity', 3)->json('data');
        $this->postJson(self::URL, $payload)->assertOk()->assertJsonPath('data.id', $batch['id']);
        $this->postJson(self::URL, [...$payload, 'quantity' => 2])->assertConflict();

        $codes = Coupon::withoutActiveScope()->with('translations')->where('coupon_batch_id', $batch['id'])->orderBy('id')->get();
        $this->assertCount(3, $codes->pluck('code')->unique());
        foreach ($codes as $coupon) {
            $this->assertMatchesRegularExpression('/^VIP-[A-F0-9]{20}$/', $coupon->code);
            $this->assertSame((int) $this->tenantA->id, (int) $coupon->tenant_id);
            $this->assertSame(1, (int) $coupon->usage_limit_global);
            $this->assertSame(1, (int) $coupon->usage_limit_per_user);
            $this->assertSame('10.00', $coupon->value);
            $this->assertSame('خصم عشرة بالمئة', $coupon->translate('ar')->name);
        }

        $export = $this->get(self::URL.'/'.$batch['id'].'/export')->assertOk()
            ->assertDownload('coupon-batch-'.$batch['id'].'.csv');
        $this->assertSame(['code', ...$codes->pluck('code')->all()], explode("\r\n", trim($export->streamedContent())));
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.data.0.id', $batch['id']);

        $this->actingAs($this->tenantAdminB, 'tenant-api');
        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson(self::URL.'/'.$batch['id'].'/export')->assertNotFound();
        $this->postJson(self::URL, $payload)->assertCreated();
    }

    public function test_each_generated_code_has_its_own_single_use_and_can_be_paused(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $batchId = $this->postJson(self::URL, $this->batchPayload())->assertCreated()->json('data.id');
        [$first, $second] = Coupon::where('coupon_batch_id', $batchId)->orderBy('id')->take(2)->get()->all();

        $path = '/api/tenant/v1/coupons/'.$first->id;
        $this->putJson($path, ['usage_limit_global' => 2])->assertUnprocessable();
        $this->deleteJson($path)->assertUnprocessable();
        $this->putJson($path, ['is_active' => 0])->assertOk();
        $this->putJson($path, ['is_active' => 1])->assertOk();

        $redemptions = app(CouponRedemptionServiceInterface::class);
        $reserve = fn (Coupon $coupon) => $redemptions->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00',
        );
        $reservation = $reserve($first);
        $this->assertNotNull($reservation);
        $this->assertNull($reserve($first));
        $redemptions->release($reservation);
        $reservation = $reserve($first);
        $this->assertNotNull($reservation);
        $redemptions->confirm($reservation);
        $this->assertNull($reserve($first));
        $this->assertNotNull($reserve($second));
    }

    public function test_batch_validation_rejects_invalid_terms_without_creating_codes(): void
    {
        $this->postJson(self::URL, $this->batchPayload())->assertUnauthorized();
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $this->postJson(self::URL, $this->batchPayload([
            'quantity' => 101,
            'prefix' => '=SUM',
            'usage_limit_global' => 10,
            'code' => ['OVERRIDE'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['quantity', 'prefix', 'usage_limit_global', 'code']);
        $this->postJson(self::URL, $this->batchPayload(['value' => '0.00']))
            ->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->assertDatabaseCount('coupon_batches', 0);
    }

    public function test_batch_routes_require_their_coupon_permissions(): void
    {
        $this->tenantAdminA->role->update(['permission_type' => TenantRolePermissionType::CUSTOM]);
        $this->tenantAdminA->unsetRelation('role');
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $this->postJson(self::URL, $this->batchPayload())->assertForbidden();
        $this->getJson(self::URL)->assertForbidden();
        $this->getJson(self::URL.'/1/export')->assertForbidden();
    }

    private function batchPayload(array $overrides = []): array
    {
        return [
            ...Arr::except($this->couponPayload(), ['code']),
            'batch_name' => 'VIP campaign',
            'quantity' => 3,
            'prefix' => 'vip',
            'request_id' => (string) Str::uuid(),
            ...$overrides,
        ];
    }
}
