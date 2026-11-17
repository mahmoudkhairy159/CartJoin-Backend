<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Enums\UserAddressType;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Modules\User\App\Models\UserAddress;
use Tests\TestCase;

/**
 * REQ-029-001 / REQ-029-002 — feature coverage for the self-service address
 * book exposed on the `user-api` surface under /me/addresses.
 *
 * Pins the owner-isolation contract (Constitution Principle I): every query is
 * scoped to the authenticated customer; a foreign address id resolves to 404,
 * never 403. Also covers the delete-clears-default-pointer edge case from the
 * 029 Clarifications and the set-default shipping/billing actions.
 *
 * NOTE: per human direction, this test file is WRITTEN but NOT EXECUTED as part
 * of the 029 audit (the suite is registered in phpunit.xml for a later human
 * run). The assertions below describe the intended contract.
 */
class UserAddressControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'name' => 'Address Test Tenant',
            'type' => 1,
            'is_active' => 1,
            'email' => 'address-tenant@example.test',
            'phone' => '+2010000001',
        ]);

        $this->owner = $this->createUser('owner', '+2020000001', 'owner@example.test');
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    // ------------------------------------------------------------------
    // 401 — unauthenticated
    // ------------------------------------------------------------------

    public function test_index_unauthenticated_is_rejected(): void
    {
        $this->getJson('/api/user/v1/me/addresses')->assertUnauthorized();
    }

    // ------------------------------------------------------------------
    // 422 — validation
    // ------------------------------------------------------------------

    public function test_store_validation_failure_returns_422(): void
    {
        $response = $this->actingAs($this->owner, 'user-api')
            ->postJson('/api/user/v1/me/addresses', [
                // missing required 'address'
                'type' => 1,
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('statusCode', 422);
    }

    // ------------------------------------------------------------------
    // 201 — create + list + show lifecycle
    // ------------------------------------------------------------------

    public function test_store_creates_address_and_returns_201(): void
    {
        $response = $this->actingAs($this->owner, 'user-api')
            ->postJson('/api/user/v1/me/addresses', [
                'address' => '123 Owner Street',
                'type' => UserAddressType::HOME->value,
                'phone' => '+2020000010',
                'label' => 'Home',
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('statusCode', 201);
        $this->assertDatabaseHas('user_addresses', [
            'user_id' => $this->owner->id,
            'tenant_id' => $this->tenant->id,
            'address' => '123 Owner Street',
            'type' => UserAddressType::HOME->value,
        ]);
    }

    public function test_index_lists_only_the_owners_addresses(): void
    {
        $mine = $this->createAddress($this->owner, 'Mine');
        $other = $this->createUser('other', '+2020000002', 'other@example.test');
        $this->createAddress($other, 'Not Mine');

        $response = $this->actingAs($this->owner, 'user-api')
            ->getJson('/api/user/v1/me/addresses');

        $response->assertOk();
        $ids = collect($response->json('data.data') ?? $response->json('data') ?? [])->pluck('id');
        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($this->createAddress($other, 'Hidden')->id, $ids);
    }

    public function test_show_returns_an_owned_address(): void
    {
        $mine = $this->createAddress($this->owner, 'Show Me');

        $response = $this->actingAs($this->owner, 'user-api')
            ->getJson('/api/user/v1/me/addresses/'.$mine->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $mine->id);
    }

    // ------------------------------------------------------------------
    // 200 — update
    // ------------------------------------------------------------------

    public function test_update_modifies_an_owned_address(): void
    {
        $mine = $this->createAddress($this->owner, 'Original');

        $response = $this->actingAs($this->owner, 'user-api')
            ->putJson('/api/user/v1/me/addresses/'.$mine->id, [
                'address' => '456 Updated Avenue',
            ]);

        $response->assertOk();
        $this->assertSame('456 Updated Avenue', $mine->fresh()->address);
    }

    // ------------------------------------------------------------------
    // Owner isolation — foreign id → 404 (never 403)
    // ------------------------------------------------------------------

    public function test_show_on_foreign_address_returns_404(): void
    {
        $other = $this->createUser('foreign', '+2020000003', 'foreign@example.test');
        $theirs = $this->createAddress($other, 'Foreign Address');

        $response = $this->actingAs($this->owner, 'user-api')
            ->getJson('/api/user/v1/me/addresses/'.$theirs->id);

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_update_on_foreign_address_returns_404(): void
    {
        $other = $this->createUser('foreign2', '+2020000004', 'foreign2@example.test');
        $theirs = $this->createAddress($other, 'Foreign Update');

        $response = $this->actingAs($this->owner, 'user-api')
            ->putJson('/api/user/v1/me/addresses/'.$theirs->id, ['address' => 'Hijacked']);

        $response->assertNotFound();
        // createAddress() stores the label with an " Address" suffix as the
        // address line; the label itself is the bare string.
        $this->assertSame('Foreign Update Address', $theirs->fresh()->address);
    }

    public function test_destroy_on_foreign_address_returns_404(): void
    {
        $other = $this->createUser('foreign3', '+2020000005', 'foreign3@example.test');
        $theirs = $this->createAddress($other, 'Foreign Delete');

        $response = $this->actingAs($this->owner, 'user-api')
            ->deleteJson('/api/user/v1/me/addresses/'.$theirs->id);

        $response->assertNotFound();
        $this->assertDatabaseHas('user_addresses', ['id' => $theirs->id]);
    }

    // ------------------------------------------------------------------
    // Set-default actions (REQ-029-002)
    // ------------------------------------------------------------------

    public function test_set_default_shipping_updates_user_pointer(): void
    {
        $mine = $this->createAddress($this->owner, 'Default Shipping');

        $response = $this->actingAs($this->owner, 'user-api')
            ->postJson('/api/user/v1/me/addresses/'.$mine->id.'/set-default-shipping');

        $response->assertOk();
        $this->assertSame($mine->id, (int) $this->localDefaults()->default_shipping_address_id);
    }

    public function test_set_default_billing_updates_user_pointer(): void
    {
        $mine = $this->createAddress($this->owner, 'Default Billing');

        $response = $this->actingAs($this->owner, 'user-api')
            ->postJson('/api/user/v1/me/addresses/'.$mine->id.'/set-default-billing');

        $response->assertOk();
        $this->assertSame($mine->id, (int) $this->localDefaults()->default_billing_address_id);
    }

    public function test_set_default_on_foreign_address_returns_404(): void
    {
        $other = $this->createUser('foreign4', '+2020000006', 'foreign4@example.test');
        $theirs = $this->createAddress($other, 'Foreign Default');

        $response = $this->actingAs($this->owner, 'user-api')
            ->postJson('/api/user/v1/me/addresses/'.$theirs->id.'/set-default-shipping');

        $response->assertNotFound();
        $this->assertNull($this->localDefaults()->default_shipping_address_id);
    }

    // ------------------------------------------------------------------
    // Delete clears the default pointer (029 Clarifications edge case)
    // ------------------------------------------------------------------

    public function test_deleting_default_shipping_address_clears_pointer(): void
    {
        $mine = $this->createAddress($this->owner, 'Default Then Deleted');
        $this->localDefaults()->update(['default_shipping_address_id' => $mine->id]);
        $this->assertSame($mine->id, (int) $this->localDefaults()->default_shipping_address_id);

        $response = $this->actingAs($this->owner, 'user-api')
            ->deleteJson('/api/user/v1/me/addresses/'.$mine->id);

        $response->assertOk();
        $this->assertDatabaseMissing('user_addresses', ['id' => $mine->id]);
        $this->assertNull($this->localDefaults()->default_shipping_address_id);
    }

    public function test_deleting_default_billing_address_clears_pointer(): void
    {
        $mine = $this->createAddress($this->owner, 'Billing Then Deleted');
        $this->localDefaults()->update(['default_billing_address_id' => $mine->id]);

        $response = $this->actingAs($this->owner, 'user-api')
            ->deleteJson('/api/user/v1/me/addresses/'.$mine->id);

        $response->assertOk();
        $this->assertNull($this->localDefaults()->default_billing_address_id);
    }

    public function test_deleting_non_default_address_leaves_pointers_intact(): void
    {
        $default = $this->createAddress($this->owner, 'Kept Default');
        $other = $this->createAddress($this->owner, 'Deleted Other');
        $this->localDefaults()->update([
            'default_shipping_address_id' => $default->id,
            'default_billing_address_id' => $default->id,
        ]);

        $response = $this->actingAs($this->owner, 'user-api')
            ->deleteJson('/api/user/v1/me/addresses/'.$other->id);

        $response->assertOk();
        $fresh = $this->localDefaults();
        $this->assertSame($default->id, (int) $fresh->default_shipping_address_id);
        $this->assertSame($default->id, (int) $fresh->default_billing_address_id);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function createUser(string $username, string $phone, string $email): User
    {
        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'phone' => $phone,
            'email' => $email,
            'tenant_id' => $this->tenant->id,
            'password' => 'Secret-1!',
            'is_active' => 1,
        ]);
    }

    private function createAddress(User $user, string $label): UserAddress
    {
        return UserAddress::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'type' => UserAddressType::HOME->value,
            'label' => $label,
            'address' => $label.' Address',
        ]);
    }

    private function localDefaults(): TenantCustomer
    {
        return TenantCustomer::query()->where('tenant_id', $this->tenant->id)->where('user_id', $this->owner->id)->firstOrFail();
    }
}
