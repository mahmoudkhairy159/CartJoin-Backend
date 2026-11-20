<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\User\App\Models\TenantCustomer;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Tests\TestCase;

final class WalletClosureObligationsTest extends TestCase
{
    use BuildsRefundFixtures, RefreshDatabase;

    public function test_pending_requested_wallet_destination_and_return_each_block_closure(): void
    {
        $this->setUpRefundFixtures();
        if (! Currency::withoutGlobalScopes()->whereKey(1)->exists()) {
            Currency::factory()->create(['id' => 1]);
        }
        $order = $this->createOrder('10.00');
        TenantCustomer::create(['tenant_id' => $this->tenantId, 'user_id' => $order->user_id]);
        $accountId = app(WalletAccountServiceInterface::class)->resolveOrCreate($this->tenantId, $order->user_id, $order->currency_id);
        $account = WalletAccount::findOrFail($accountId);
        $command = new WalletAccountStatusCommand($this->tenantId, $account->public_id, 'customer_request');
        $service = app(WalletReportingServiceInterface::class);
        $refund = Refund::factory()->create(['tenant_id' => $this->tenantId, 'order_id' => $order->id,
            'currency_id' => $order->currency_id, 'status' => RefundStatus::PENDING, 'funding_rail' => RefundFundingRail::EXTERNAL,
            'destination' => RefundDestination::WALLET, 'amount' => '5.00']);
        try {
            $service->beginClosing($command);
            self::fail('An in-flight store-credit refund must block closure.');
        } catch (WalletStateConflictException $conflict) {
            self::assertSame('wallet-close-blocked', $conflict->getErrorCode());
        }
        $refund->update(['status' => RefundStatus::FAILED]);
        $return = ReturnRequest::create(['tenant_id' => $this->tenantId, 'order_id' => $order->id, 'user_id' => $order->user_id,
            'return_number' => 'RETURN-001', 'status' => ReturnStatus::APPROVED, 'requested_refund_method' => ReturnRefundMethod::STORE_CREDIT]);
        try {
            $service->beginClosing($command);
            self::fail('An approved return with a wallet preference must block closure.');
        } catch (WalletStateConflictException $conflict) {
            self::assertSame('wallet-close-blocked', $conflict->getErrorCode());
        }
        $return->update(['status' => ReturnStatus::REJECTED]);
        $service->beginClosing($command);
        $order->forceFill(['wallet_total' => '1.00', 'external_payment_due' => '9.00'])->save();
        try {
            $service->close($command);
            self::fail('Final closure must recheck purchases that appeared after closing began.');
        } catch (WalletStateConflictException $conflict) {
            self::assertSame('wallet-close-blocked', $conflict->getErrorCode());
        }
        $order->forceFill(['wallet_total' => '0.00', 'external_payment_due' => '10.00'])->save();
        $service->close($command);
        $late = Refund::factory()->create(['tenant_id' => $this->tenantId, 'order_id' => $order->id,
            'currency_id' => $order->currency_id, 'status' => RefundStatus::SUCCEEDED, 'funding_rail' => null,
            'destination' => RefundDestination::WALLET, 'amount' => '5.00']);
        $result = app(WalletRefundInterface::class)->applySuccessfulRefund(new SuccessfulWalletRefundData(
            tenantId: $this->tenantId, userId: (int) $order->user_id, orderId: (int) $order->id, refundId: $late->id,
            currencyId: (int) $order->currency_id, destination: RefundDestination::WALLET, successfulTotal: '5.00', items: [], correlationId: 'refund:'.$late->id,
        ));
        self::assertCount(1, $result->recoveryCasePublicIds);
        self::assertSame(WalletAccountStatus::CLOSED, $account->fresh()->status);
        self::assertSame('0.00', $account->fresh()->balance);
    }
}
