<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

/**
 * specs/080 — the platform reconciliation accepts an optional tenant scope;
 * without it the cross-tenant table is unchanged.
 */
final class GiftCardPlatformReconciliationTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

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
