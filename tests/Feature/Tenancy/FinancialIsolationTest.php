<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Models\Refund;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Models\WalletAccount;
use Tests\TestCase;

final class FinancialIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<class-string<Model>> */
    private const MODELS = [
        Order::class,
        Payment::class,
        Refund::class,
        CommissionAdjustment::class,
        Settlement::class,
        Payout::class,
        WalletAccount::class,
        GiftCard::class,
        LoyaltyAccount::class,
    ];

    public function test_every_financial_query_carries_the_current_tenant_predicate(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);

        app(TenantContextInterface::class)->run(
            $tenant,
            Surface::CONSOLE,
            Origin::UNIT_OF_WORK,
            function () use ($tenant): void {
                foreach (self::MODELS as $model) {
                    $query = $model::query();
                    self::assertStringContainsString('tenant_id', strtolower($query->toSql()), $model);
                    self::assertContains($tenant->getKey(), $query->getBindings(), $model);
                }
            },
        );
    }
}
