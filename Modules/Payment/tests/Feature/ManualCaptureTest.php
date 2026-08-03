<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Tests\TestCase;

class ManualCaptureTest extends TestCase
{
    use RefreshDatabase;

    protected PaymentServiceInterface $paymentService;

    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentService = app(PaymentServiceInterface::class);
        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;
        Storage::fake('private');
    }

    public function test_cod_lifecycle_awaiting_confirmation_to_paid(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);

        $result = $this->paymentService->approveManualCapture(
            $payment->id,
            TenantAdmin::class,
            1,
        );

        $this->assertEquals(PaymentStatus::PAID, $result->status);
        $this->assertNotNull($result->paid_at);
        $this->assertEquals(1, (int) $result->confirmed_by_id);
        $this->assertEquals(TenantAdmin::class, $result->confirmed_by_type);
    }

    public function test_bank_transfer_lifecycle_awaiting_to_pending_approval_to_paid(): void
    {
        $order = $this->createOrder('100.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::AWAITING_CONFIRMATION);

        $user = User::factory()->create();

        // Step 1: User uploads proof → pending_approval.
        $file = UploadedFile::fake()->image('proof.jpg');
        $afterUpload = $this->paymentService->uploadProof($payment->id, (int) $user->id, $file);

        $this->assertEquals(PaymentStatus::PENDING_APPROVAL, $afterUpload->status);
        $this->assertNotNull($afterUpload->proof_path);
        $this->assertNotEmpty($afterUpload->getRawOriginal('proof_path'));

        // Step 2: Tenant admin approves → paid.
        Event::fake();
        $afterApprove = $this->paymentService->approveManualCapture(
            $payment->id,
            TenantAdmin::class,
            1,
        );

        $this->assertEquals(PaymentStatus::PAID, $afterApprove->status);
        $this->assertEquals(1, (int) $afterApprove->confirmed_by_id);
        Event::assertDispatched(PaymentSucceeded::class);
    }

    public function test_reject_returns_to_awaiting_confirmation_and_clears_proof(): void
    {
        $order = $this->createOrder('100.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::PENDING_APPROVAL, 'proofs/receipt.jpg');

        $result = $this->paymentService->rejectManualCapture(
            $payment->id,
            'Unclear receipt',
            TenantAdmin::class,
            1,
        );

        $this->assertEquals(PaymentStatus::AWAITING_CONFIRMATION, $result->status);
        $this->assertNull($result->getRawOriginal('proof_path'));
        $this->assertNull($result->confirmed_by_id);
    }

    public function test_reject_fires_manual_capture_rejected_event(): void
    {
        $order = $this->createOrder('100.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::AWAITING_CONFIRMATION);

        Event::fake();
        $this->paymentService->rejectManualCapture(
            $payment->id,
            'Wrong amount',
            TenantAdmin::class,
            1,
        );

        Event::assertDispatched(function (ManualCaptureRejected $event): bool {
            return $event->reason === 'Wrong amount';
        });
    }

    public function test_approve_online_gateway_payment_is_rejected(): void
    {
        $order = $this->createOrder('100.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::PAYMOB, PaymentStatus::PENDING);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not supported for online');

        $this->paymentService->approveManualCapture(
            $payment->id,
            TenantAdmin::class,
            1,
        );
    }

    public function test_reject_online_gateway_payment_is_rejected(): void
    {
        $order = $this->createOrder('100.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::PAYMOB, PaymentStatus::PENDING);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not supported for online');

        $this->paymentService->rejectManualCapture(
            $payment->id,
            'reason',
            TenantAdmin::class,
            1,
        );
    }

    public function test_approve_is_idempotent_when_already_paid(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::COD, PaymentStatus::PAID);

        $result = $this->paymentService->approveManualCapture(
            $payment->id,
            TenantAdmin::class,
            1,
        );

        // No exception, returns the payment as-is.
        $this->assertEquals(PaymentStatus::PAID, $result->status);
    }

    public function test_upload_proof_only_allowed_for_bank_transfer(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);

        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('proof.jpg');

        $this->expectException(\InvalidArgumentException::class);
        $this->paymentService->uploadProof($payment->id, (int) $user->id, $file);
    }

    public function test_upload_proof_only_when_awaiting_confirmation(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::PAID);

        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('proof.jpg');

        $this->expectException(\InvalidArgumentException::class);
        $this->paymentService->uploadProof($payment->id, (int) $user->id, $file);
    }

    public function test_proof_path_never_exposed_as_public_attribute(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::PENDING_APPROVAL, 'proofs/secret.jpg');

        $array = $payment->toArray();

        $this->assertArrayNotHasKey('proof_path', $array);
        $this->assertStringNotContainsString('secret.jpg', json_encode($array));
    }

    public function test_zero_total_cod_query_returns_no_system_credit_row(): void
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => '0.00',
        ]);

        $this->paymentService->ensureZeroTotalSettlement($order);

        $codPayments = Payment::where('provider', PaymentGatewayProvider::COD)->count();
        $this->assertEquals(0, $codPayments);

        $systemPayments = Payment::where('provider', PaymentGatewayProvider::SYSTEM_CREDIT)->count();
        $this->assertEquals(1, $systemPayments);
    }

    public function test_two_cod_orders_persist_with_null_provider_transaction_id(): void
    {
        $order1 = $this->createOrder('50.00');
        $order2 = $this->createOrder('75.00');

        $this->createPayment($order1, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);
        $this->createPayment($order2, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);

        $this->assertEquals(
            2,
            Payment::where('provider', PaymentGatewayProvider::COD)->count(),
        );
    }

    protected function createOrder(string $grandTotal): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'grand_total' => $grandTotal,
        ]);
    }

    protected function createPayment(
        Order $order,
        PaymentGatewayProvider $provider,
        PaymentStatus $status,
        ?string $proofPath = null,
    ): Payment {
        return Payment::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'provider' => $provider,
            'amount' => $order->grand_total,
            'status' => $status,
            'proof_path' => $proofPath,
        ]);
    }
}
