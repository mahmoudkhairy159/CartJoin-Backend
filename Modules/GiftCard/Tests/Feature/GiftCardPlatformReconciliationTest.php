<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Services\GiftCardReconciliationRunService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

/**
 * specs/080 — the platform reconciliation accepts an optional tenant scope;
 * without it the cross-tenant table is unchanged.
 */
final class GiftCardPlatformReconciliationTest extends TestCase
{
    use CreatesGiftCardFixtures, RefreshDatabase;

    private const REPORTS = ['overview', 'reconciliation', 'security-alerts'];

    private function admin(bool $allowed): Admin
    {
        $role = Role::create(['permission_type' => $allowed ? 'all' : 'custom', 'permissions' => $allowed ? null : []]);

        return Admin::create([
            'name' => 'Card reporting', 'username' => 'card_reporting',
            'email' => 'card-reporting@example.test', 'phone' => '+201012345678',
            'role_id' => $role->id, 'password' => 'Example-1!', 'is_active' => 1,
        ]);
    }

    public function test_permissions_are_checked_before_disclosing_tenant_validation(): void
    {
        foreach (self::REPORTS as $report) {
            $this->getJson("/api/admin/v1/gift-card-$report?tenantId=invalid")->assertUnauthorized();
        }

        $this->actingAs($this->admin(false), 'admin-api');
        foreach (self::REPORTS as $report) {
            $this->getJson("/api/admin/v1/gift-card-$report?tenantId=invalid")->assertForbidden();
        }
    }

    public function test_admin_reports_validate_tenant_scope_and_restrict_the_latest_findings(): void
    {
        $this->actingAs($this->admin(true), 'admin-api');
        foreach (self::REPORTS as $report) {
            $this->getJson("/api/admin/v1/gift-card-$report?tenantId=999999")
                ->assertUnprocessable()->assertJsonValidationErrors('tenantId')->assertJsonPath('statusCode', 422);
        }

        $first = $this->giftCardFixture('10.00');
        $second = $this->giftCardFixture('20.00');
        $runs = app(GiftCardReconciliationRunService::class);
        foreach ([$first, $second] as $card) {
            $run = $runs->scheduled((int) $card->tenant_id, now()->toDateString());
            $runs->run((int) $card->tenant_id, $run->public_id);
        }

        $url = '/api/admin/v1/gift-card-';
        $this->getJson($url.'overview?per_page=1')->assertOk()
            ->assertJsonPath('data.summary.tenants', 2)->assertJsonCount(1, 'data.rows');
        $this->getJson($url.'overview?tenantId='.$first->tenant_id.'&per_page=200')->assertOk()
            ->assertJsonPath('data.summary.tenants', 1)->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonPath('data.rows.0.tenant_id', (int) $first->tenant_id);
        $this->getJson($url.'reconciliation')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($url.'reconciliation?tenantId='.$second->tenant_id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.tenant_id', (int) $second->tenant_id);

        $first->forceFill(['legacy_quarantined_at' => now()])->saveOrFail();
        $this->getJson($url.'security-alerts?tenantId='.$first->tenant_id)->assertOk()
            ->assertJsonPath('data.quarantined_cards', 1);
        $this->getJson($url.'security-alerts?tenantId='.$second->tenant_id)->assertOk()
            ->assertJsonPath('data.quarantined_cards', 0);
    }

    public function test_unfiltered_reconciliation_lists_every_tenant_with_cards(): void
    {
        $first = $this->giftCardFixture('10.00');
        $second = $this->giftCardFixture('20.00');

        $rows = app(GiftCardServiceInterface::class)->platformReconciliation();

        $tenantIds = array_column($rows, 'tenant_id');
        $this->assertContains($first->tenant_id, $tenantIds);
        $this->assertContains($second->tenant_id, $tenantIds);
        $this->assertCount(2, $tenantIds);
    }

    public function test_tenant_scope_returns_only_that_tenant_row(): void
    {
        $first = $this->giftCardFixture('10.00');
        $this->giftCardFixture('20.00');

        $rows = app(GiftCardServiceInterface::class)->platformReconciliation((int) $first->tenant_id);

        $this->assertCount(1, $rows);
        $this->assertSame((int) $first->tenant_id, $rows[0]['tenant_id']);
    }

    public function test_tenant_scope_for_a_tenant_without_cards_returns_no_rows(): void
    {
        $this->giftCardFixture('10.00');

        $rows = app(GiftCardServiceInterface::class)->platformReconciliation(999999);

        $this->assertSame([], $rows);
    }
}
