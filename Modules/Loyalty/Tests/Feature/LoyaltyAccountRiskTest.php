<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Account suspend/resume guards + risk-visibility. US5.
 */
final class LoyaltyAccountRiskTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_suspend_and_resume_transition(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture();
        $service = app(LoyaltyAccountServiceInterface::class);

        $suspended = $service->suspendAccount($tenant->id, 1, $account->public_id, 'fraud review');
        $this->assertSame(LoyaltyAccountStatus::SUSPENDED->key(), $suspended['status']);

        $resumed = $service->resumeAccount($tenant->id, 1, $account->public_id);
        $this->assertSame(LoyaltyAccountStatus::ACTIVE->key(), $resumed['status']);
    }

    public function test_suspend_non_active_account_is_conflict(): void
    {
        $this->expectException(LoyaltyStateConflictException::class);

        [$tenant, , , , , $account] = $this->loyaltyFixture();
        $service = app(LoyaltyAccountServiceInterface::class);
        $service->suspendAccount($tenant->id, 1, $account->public_id, 'first');
        // Already suspended → conflict.
        $service->suspendAccount($tenant->id, 1, $account->public_id, 'second');
    }

    public function test_staff_cannot_see_an_unrelated_customer_or_program_through_a_stale_account(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture();
        [, , $otherProgram, , $unrelated] = $this->loyaltyFixture();
        DB::table('loyalty_accounts')->where('id', $account->id)->update([
            'user_id' => $unrelated->id, 'loyalty_program_id' => $otherProgram->id,
        ]);
        $service = app(LoyaltyAccountServiceInterface::class);
        self::assertNull($service->showAccount($tenant->id, $account->public_id)['user']);
        $listed = $service->listAccounts($tenant->id)['items'][0];
        self::assertNull($listed->user);
        self::assertNull($listed->loyaltyProgram);

        DB::table('tenant_customers')->insert(['tenant_id' => $tenant->id, 'user_id' => $unrelated->id]);
        self::assertSame($unrelated->id, $service->showAccount($tenant->id, $account->public_id)['user']['id']);
    }
}
