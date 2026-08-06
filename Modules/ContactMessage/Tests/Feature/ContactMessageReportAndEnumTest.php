<?php

declare(strict_types=1);

namespace Modules\ContactMessage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\ContactMessage\App\Enums\ContactMessageStatus;
use Modules\ContactMessage\App\Models\ContactMessage;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-041-001 — Report controller error handling.
 * REQ-041-016 — Enum standard helper set.
 */
class ContactMessageReportAndEnumTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Admin $platformAdmin;

    private User $userA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'CMRPT_A',
            'email' => 'cmrpt-a@example.test',
            'phone' => '+9500000001',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Report Admin',
            'username' => 'cmrpt_platform_admin',
            'email' => 'cmrpt.platform@example.test',
            'phone' => '9600000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->userA = User::create([
            'name' => 'Report User',
            'username' => 'cmrpt_user_a',
            'email' => 'cmrpt.user.a@example.test',
            'phone' => '+9700000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    // ─── Reports: index ─────────────────────────────────────────────────

    public function test_report_index_returns_paginated_data(): void
    {
        ContactMessage::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'name' => 'Reporter',
            'phone' => '+9980000001',
            'message' => 'Report test',
            'status' => ContactMessageStatus::NEW,
        ]);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/reports/contact-messages')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_report_index_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/reports/contact-messages')
            ->assertUnauthorized();
    }

    // ─── Enum: Standard Helpers ──────────────────────────────────────────

    public function test_enum_get_values_returns_all_int_values(): void
    {
        $this->assertEquals([1, 2, 3, 4], ContactMessageStatus::getValues());
    }

    public function test_enum_get_names_returns_all_case_names(): void
    {
        $this->assertEquals(
            ['NEW', 'IN_REVIEW', 'REPLIED', 'CLOSED'],
            ContactMessageStatus::getNames(),
        );
    }

    public function test_enum_to_array_maps_names_to_values(): void
    {
        $expected = [
            'NEW' => 1,
            'IN_REVIEW' => 2,
            'REPLIED' => 3,
            'CLOSED' => 4,
        ];
        $this->assertEquals($expected, ContactMessageStatus::toArray());
    }

    public function test_enum_is_valid_value(): void
    {
        $this->assertTrue(ContactMessageStatus::isValidValue(1));
        $this->assertTrue(ContactMessageStatus::isValidValue('2'));
        $this->assertFalse(ContactMessageStatus::isValidValue(99));
    }

    public function test_enum_is_valid_name(): void
    {
        $this->assertTrue(ContactMessageStatus::isValidName('NEW'));
        $this->assertTrue(ContactMessageStatus::isValidName('CLOSED'));
        $this->assertFalse(ContactMessageStatus::isValidName('INVALID'));
    }

    public function test_enum_label_returns_string(): void
    {
        $this->assertIsString(ContactMessageStatus::NEW->label());
        $this->assertIsString(ContactMessageStatus::CLOSED->label());
    }

    public function test_enum_values_legacy_alias(): void
    {
        $this->assertEquals(ContactMessageStatus::getValues(), ContactMessageStatus::values());
    }

    public function test_enum_labels_legacy_alias(): void
    {
        $this->assertEquals(
            array_map(fn ($c) => $c->label(), ContactMessageStatus::cases()),
            ContactMessageStatus::labels(),
        );
    }
}
