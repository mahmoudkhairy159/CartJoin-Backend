<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\SellerApplicationStatus;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SellerCommercePersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_applications_hide_credentials_and_a_decision_cannot_be_replayed(): void
    {
        Mail::fake();
        $id = (string) Str::uuid();
        DB::table('seller_applications')->insert([
            'email' => 'review@example.test', 'phone' => '01234567890', 'name_en' => 'Seller',
            'name_ar' => 'بائع', 'owner_name' => 'Applicant', 'reference' => $id,
            'status' => SellerApplicationStatus::Pending->value, 'challenge_expires_at' => now(),
            'password_hash' => 'private',
        ]);
        $reviewer = Admin::factory()->superAdmin()->create();
        $this->actingAs($reviewer, 'admin-api');
        $url = '/api/admin/v1/seller-applications';
        $this->getJson($url)->assertOk()->assertJsonPath('data.records.0.reference', $id)
            ->assertJsonMissingPath('data.records.0.password_hash')->assertJsonMissingPath('data.records.0.challenge_hash');
        $this->postJson("{$url}/{$id}/review", ['approve' => false])->assertOk();
        $this->postJson("{$url}/{$id}/review", ['approve' => true])->assertNotFound();
        $this->assertDatabaseHas('seller_applications', [
            'reference' => $id, 'status' => SellerApplicationStatus::Rejected->value,
            'password_hash' => null, 'vendor_id' => null, 'reviewed_by' => $reviewer->id,
        ]);
        $this->assertDatabaseMissing('vendors', ['email' => 'review@example.test']);
    }

    public function test_replacement_validates_the_entire_set_before_one_scoped_branch_insert(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $link = $this->link($tenant, $vendor);
        $foreign = $this->link($other, $vendor);
        $branch = fn (Tenant $store) => TenantBranch::forceCreate([
            'tenant_id' => $store->id, 'status' => TenantBranchStatus::ACTIVE,
        ])->id;
        $foreignBranch = $branch($other);
        $ids = [$branch($tenant), $branch($tenant), $branch($tenant)];
        $data = [
            'timezone' => 'UTC', 'delivery_areas' => [], 'hours' => null,
            'branches' => array_map(fn ($id) => [
                'branch_id' => $id, 'can_stock' => 1, 'can_fulfill' => 0,
            ], array_reverse($ids)),
        ];
        $this->actingAs($this->staff($tenant), 'tenant-api');
        $url = "/api/tenant/v1/tenant-vendors/{$link->id}/fulfillment";
        $inserts = 0;
        DB::listen(function (QueryExecuted $query) use (&$inserts): void {
            if (str_starts_with($query->sql, 'insert into') && str_contains($query->sql, 'branch_vendor_access')) {
                $inserts++;
            }
        });
        $this->putJson($url, $data)->assertOk()->assertJsonPath('data.branches.0.can_fulfill', 0)
            ->assertJsonPath('data.branches.*.branch_id', $ids);
        $this->putJson("/api/tenant/v1/tenant-vendors/{$foreign->id}/fulfillment", $data)->assertNotFound();
        $data['branches'][0]['branch_id'] = $foreignBranch;
        $this->putJson($url, $data)->assertNotFound();
        $this->getJson($url)->assertOk()->assertJsonPath('data.branches.*.branch_id', $ids);
        $this->assertDatabaseHas('tenant_vendors', ['id' => $link->id, 'requires_branch_assignment' => 1]);
        $data['branches'] = [];
        $this->putJson($url, $data)->assertOk()->assertJsonCount(0, 'data.branches');
        $this->assertDatabaseHas('tenant_vendors', ['id' => $link->id, 'requires_branch_assignment' => 0]);
        self::assertSame(1, $inserts);
    }

    public function test_placement_pages_and_writes_exclude_other_sellers_and_other_stores(): void
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $mine = $this->link($tenant, $vendor);
        $sibling = $this->link($tenant, Vendor::factory()->create());
        $foreign = $this->link(Tenant::factory()->create(), $vendor);
        $creator = $this->staff($tenant);
        $verifier = $this->staff($tenant);
        $currency = Currency::factory()->create();
        $placement = fn (TenantVendor $link, int $day) => DB::table('seller_placements')->insertGetId([
            'tenant_id' => $link->tenant_id, 'vendor_id' => $link->vendor_id, 'product_id' => $day,
            'amount' => '12.50', 'currency_id' => $currency->id, 'created_by' => $creator->id,
            'starts_at' => now()->addDays($day), 'ends_at' => now()->addDays($day)->addHour(),
        ]);
        $ids = array_map(fn (int $day) => $placement($mine, $day), range(1, 21));
        $other = $placement($sibling, 22);
        $outside = $placement($foreign, 1);
        $url = "/api/tenant/v1/tenant-vendors/{$mine->id}/placements";
        $this->actingAs($creator, 'tenant-api');
        $this->getJson($url)->assertOk()->assertJsonPath('data.last_page', 2)
            ->assertJsonCount(20, 'data.records')->assertJsonPath('data.records.0.id', $ids[20]);
        $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(1, 'data.records')
            ->assertJsonPath('data.records.0.id', $ids[0]);
        $this->getJson("/api/tenant/v1/tenant-vendors/{$foreign->id}/placements")->assertNotFound();
        $payload = ['payment_reference' => 'transfer-01'];
        $this->postJson("{$url}/{$ids[0]}/verify", $payload)->assertUnprocessable();
        $this->actingAs($verifier, 'tenant-api');
        foreach ([$other, $outside] as $wrongId) {
            $this->postJson("{$url}/{$wrongId}/verify", $payload)->assertNotFound();
            $this->deleteJson("{$url}/{$wrongId}")->assertNotFound();
        }
        $this->postJson("{$url}/{$ids[0]}/verify", $payload)->assertOk();
        $this->assertDatabaseHas('seller_placements', [
            'id' => $ids[0], 'payment_reference' => 'TRANSFER-01', 'verified_by' => $verifier->id,
        ]);
        $this->getJson($url.'?page=2')->assertOk()->assertJsonMissingPath('data.records.0.payment_reference');
        $this->deleteJson("{$url}/{$ids[0]}")->assertOk();
        $this->actingAs($creator, 'tenant-api')->deleteJson("{$url}/{$ids[0]}")->assertOk();
        $this->assertDatabaseHas('seller_placements', ['id' => $ids[0], 'cancelled_by' => $verifier->id]);
        $this->actingAs($verifier, 'tenant-api')->postJson("{$url}/{$ids[1]}/verify", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('payment_reference');
    }

    private function link(Tenant $tenant, Vendor $vendor): TenantVendor
    {
        return TenantVendor::create([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED,
        ]);
    }

    private function staff(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['tenant-vendors.show', 'tenant-vendors.placements-manage',
                'tenant-vendors.placements-verify', 'tenant-vendors.fulfillment-update'],
        ]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
    }
}
