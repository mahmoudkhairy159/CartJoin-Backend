<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\SellerApplicationStatus;
use Tests\TestCase;

final class SellerRequestValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_submission_cannot_assign_its_own_review_state(): void
    {
        Mail::fake();
        $this->postJson('/api/platform/v1/seller-applications', [
            'email' => 'seller@example.test',
            'phone' => '+12025550198',
            'owner_name' => 'Vendor Owner',
            'name_en' => 'Seller shop',
            'name_ar' => 'متجر البائع',
            'status' => SellerApplicationStatus::Approved->value,
            'tenant_id' => 999,
        ])->assertAccepted()->assertJsonPath('success', true);
        $this->assertDatabaseHas('seller_applications', [
            'email' => 'seller@example.test',
            'status' => SellerApplicationStatus::VerificationRequired->value,
        ]);
    }

    public function test_seller_submission_and_verification_keep_distinct_requirements(): void
    {
        Mail::fake();
        $url = '/api/platform/v1/seller-applications';
        $this->postJson($url, ['email' => 'invalid', 'phone' => '123'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone', 'owner_name', 'name_en', 'name_ar']);
        $this->postJson($url.'/verify', [
            'email' => 'seller@example.test',
            'code' => 'short',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['code', 'password']);
        Mail::assertNothingOutgoing();
    }

    public function test_only_authenticated_platform_reviewers_can_submit_a_decision(): void
    {
        $url = '/api/admin/v1/seller-applications/'.Str::uuid().'/review';
        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api')
            ->postJson($url, ['approve' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('approve');
    }

    public function test_placement_creation_and_verification_require_their_own_permission_and_inputs(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['tenant-vendors.show', 'tenant-vendors.placements-manage'],
        ]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $url = '/api/tenant/v1/tenant-vendors/1/placements';
        $this->actingAs($actor, 'tenant-api')->postJson($url, [
            'amount' => '0.001',
            'product_id' => 0,
            'starts_at' => now()->addDays(2)->toIso8601String(),
            'ends_at' => now()->addDay()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['product_id', 'amount', 'ends_at']);
        $this->postJson($url.'/1/verify')->assertForbidden();

        $verificationRole = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['tenant-vendors.show', 'tenant-vendors.placements-verify'],
        ]);
        $verifier = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $verificationRole->id]);
        $this->actingAs($verifier, 'tenant-api')
            ->postJson($url.'/1/verify', ['payment_reference' => 'bad reference!'])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_reference');
        $this->postJson($url.'/1/verify', ['payment_reference' => 123])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_reference');
    }
}
