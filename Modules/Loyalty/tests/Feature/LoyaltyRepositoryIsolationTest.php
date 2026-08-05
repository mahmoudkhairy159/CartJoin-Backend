<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Tenant isolation is absolute. Wrong-tenant lookups must return no record
 * (never a 403-equivalent that leaks existence). Constitution Principle I.
 */
final class LoyaltyRepositoryIsolationTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_wrong_tenant_program_lookup_returns_null(): void
    {
        [$tenantA, , $programA] = $this->loyaltyFixture();
        [$tenantB] = $this->loyaltyFixture();

        $repo = app(LoyaltyProgramRepositoryInterface::class);
        $result = $repo->findByPublicId($tenantB->id, $programA->public_id);

        $this->assertNull($result);
    }

    public function test_wrong_tenant_account_lookup_returns_null(): void
    {
        [$tenantA, , , , , $accountA] = $this->loyaltyFixture();
        [$tenantB] = $this->loyaltyFixture();

        $repo = app(LoyaltyAccountRepositoryInterface::class);
        $result = $repo->findByPublicId($tenantB->id, $accountA->public_id);

        $this->assertNull($result);
    }

    public function test_correct_tenant_lookups_resolve(): void
    {
        [$tenant, , $program, , , $account] = $this->loyaltyFixture();

        $programRepo = app(LoyaltyProgramRepositoryInterface::class);
        $accountRepo = app(LoyaltyAccountRepositoryInterface::class);

        $this->assertNotNull($programRepo->findByPublicId($tenant->id, $program->public_id));
        $this->assertNotNull($accountRepo->findByPublicId($tenant->id, $account->public_id));
    }

    public function test_query_for_tenant_only_returns_own_rows(): void
    {
        [$tenantA, , , , , $accountA] = $this->loyaltyFixture();
        [$tenantB] = $this->loyaltyFixture();

        $repo = app(LoyaltyAccountRepositoryInterface::class);
        $countA = $repo->queryForTenant($tenantA->id)->count();
        $countB = $repo->queryForTenant($tenantB->id)->count();

        $this->assertSame(1, $countA);
        $this->assertSame(1, $countB);
    }
}
