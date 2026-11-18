<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Contracts\CartRecoveryPurchaseReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CartRecoveryPurchaseReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovery_read_is_scoped_to_both_store_and_customer_not_signup_origin(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $otherTenant->id]);
        $otherCustomer = User::factory()->create();
        $currency = Currency::factory()->create();
        $observed = CarbonImmutable::now()->subHour();
        $this->order($otherTenant, $customer, $currency, $observed->addMinute());
        $this->order($tenant, $otherCustomer, $currency, $observed->addMinute());

        $tenant->run(function () use ($tenant, $customer, $currency, $observed): void {
            $read = app(CartRecoveryPurchaseReadInterface::class);
            self::assertFalse($read->hasAfter($tenant->id, $customer->id, $observed));
            $this->order($tenant, $customer, $currency, $observed->subDay());
            self::assertFalse($read->hasAfter($tenant->id, $customer->id, $observed));
            $this->order($tenant, $customer, $currency, $observed);
            self::assertTrue($read->hasAfter($tenant->id, $customer->id, $observed));
        });
    }

    public function test_a_later_recording_or_cancelled_attempt_still_suppresses_without_claiming_conversion(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = User::factory()->create();
        $currency = Currency::factory()->create();
        $observed = CarbonImmutable::now()->subHour();
        $order = $this->order($tenant, $customer, $currency, $observed->subDay());
        $order->forceFill(['created_at' => $observed->addMinute(), 'status' => OrderStatus::CANCELLED])->save();
        $tenant->run(fn () => self::assertTrue(app(CartRecoveryPurchaseReadInterface::class)->hasAfter($tenant->id, $customer->id, $observed)));
    }

    public function test_missing_or_wrong_tenant_context_fails_closed(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $customer = User::factory()->create();
        foreach ([null, $otherTenant] as $context) {
            app(TenantContextInterface::class)->end();
            if ($context) {
                app(TenantContextInterface::class)->initialize($context, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
            }
            try {
                app(CartRecoveryPurchaseReadInterface::class)->hasAfter($tenant->id, $customer->id, CarbonImmutable::now());
                self::fail('A mismatched context cannot permit a recovery send.');
            } catch (DomainException) {
                self::assertTrue(true);
            }
        }
        app(TenantContextInterface::class)->end();
    }

    private function order(Tenant $tenant, User $customer, Currency $currency, CarbonImmutable $placed): Order
    {
        return $tenant->run(fn () => Order::factory()->create([
            'tenant_id' => $tenant->id, 'user_id' => $customer->id, 'currency_id' => $currency->id,
            'placed_at' => $placed, 'created_at' => $placed,
        ]));
    }
}
