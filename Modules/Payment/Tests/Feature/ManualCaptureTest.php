<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Http\Controllers\Tenant\PaymentController;
use Modules\Payment\App\Listeners\NotifyBuyerOfManualCaptureRejection;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Tests\TestCase;

class ManualCaptureTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    protected PaymentServiceInterface $paymentService;

    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentService = app(PaymentServiceInterface::class);
        $this->tenant = $this->tenantInContext();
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

        $user = User::factory()->create(['tenant_id' => $this->tenantId]);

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

    public function test_proof_download_returns_not_found_when_the_stored_path_is_stale(): void
    {
        config(['payment.proof_disk' => 'private']);
        $payment = $this->createPayment(
            $this->createOrder('100.00'),
            PaymentGatewayProvider::BANK_TRANSFER,
            PaymentStatus::PENDING_APPROVAL,
            'payments/proof/invoice-7.png',
        );

        $response = TestResponse::fromBaseResponse(app(PaymentController::class)->proof($payment->id));

        $response->assertNotFound()->assertJsonPath('statusCode', 404);
    }

    public function test_proof_download_streams_the_file_from_the_private_disk(): void
    {
        config(['payment.proof_disk' => 'private']);
        $path = 'payments/proof/invoice-7.png';
        $image = file_get_contents(__DIR__.'/../../Database/Seeders/fixtures/demo-proof.png');
        $this->assertIsString($image);
        Storage::disk('private')->put($path, $image);
        $payment = $this->createPayment(
            $this->createOrder('100.00'),
            PaymentGatewayProvider::BANK_TRANSFER,
            PaymentStatus::PENDING_APPROVAL,
            $path,
        );

        $response = TestResponse::fromBaseResponse(app(PaymentController::class)->proof($payment->id));

        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($image, $response->streamedContent());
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

        Event::assertDispatched(function (ManualCaptureRejected $event) use ($order): bool {
            return $event->reason === 'Wrong amount'
                && $event->payment->relationLoaded('order')
                && $event->payment->relationLoaded('invoice')
                && $event->payment->order instanceof Order
                && (int) $event->payment->order->id === (int) $order->id
                && $event->payment->invoice === null;
        });
    }

    public function test_reject_reverts_the_orders_payment_status_to_awaiting_confirmation(): void
    {
        $order = $this->createOrder('100.00');
        $order->forceFill(['payment_status' => OrderPaymentStatus::PENDING_APPROVAL->value])->save();
        $payment = $this->createPayment($order, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::PENDING_APPROVAL, 'proofs/receipt.jpg');

        $this->paymentService->rejectManualCapture($payment->id, 'Blurry', TenantAdmin::class, 1);

        $this->assertEquals(OrderPaymentStatus::AWAITING_CONFIRMATION, $order->fresh()->payment_status);
    }

    public function test_approve_marks_the_orders_payment_status_paid(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);

        $this->paymentService->approveManualCapture($payment->id, TenantAdmin::class, 1);

        $fresh = $order->fresh();
        $this->assertEquals(OrderPaymentStatus::PAID, $fresh->payment_status);
        $this->assertNotNull($fresh->paid_at);
    }

    public function test_rejection_listener_notifies_buyer_when_order_was_not_eager_loaded(): void
    {
        $user = User::factory()->create(['tenant_id' => $this->tenantId]);
        $order = $this->createOrder('100.00');
        $order->forceFill(['user_id' => $user->id])->save();

        $payment = $this->createPayment(
            $order,
            PaymentGatewayProvider::BANK_TRANSFER,
            PaymentStatus::PENDING_APPROVAL,
            'proofs/receipt.jpg',
        );

        // Simulate a queued SerializesModels restore that only reloads the
        // Payment row — no relations attached.
        $restored = Payment::query()->findOrFail($payment->id);
        $this->assertFalse($restored->relationLoaded('order'));

        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('sendToUser')
            ->once()
            ->withArgs(function ($notifiedUser, $title, $message, $channels, $data) use ($user, $order, $payment): bool {
                return (int) $notifiedUser->id === (int) $user->id
                    && $channels === ['database']
                    && (int) $data['order_id'] === (int) $order->id
                    && (int) $data['payment_id'] === (int) $payment->id
                    && (int) $data['tenant_id'] === $this->tenantId
                    && is_string($title)
                    && is_string($message)
                    && str_contains($message, 'Unclear receipt');
            });

        $listener = new NotifyBuyerOfManualCaptureRejection($notifications);
        $listener->handle(new ManualCaptureRejected($restored, 'Unclear receipt'));

        $this->assertTrue($restored->relationLoaded('order'));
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

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $result = $this->paymentService->approveManualCapture($payment->id, TenantAdmin::class, 1);
            $reads = collect(DB::getQueryLog())->pluck('query')->map(
                static fn (string $sql) => preg_replace('/["\x60]/', '', strtolower($sql))
            )->filter(static fn (string $sql) => preg_match('/from (payments|tenants)\b/', $sql))->values();
        } finally {
            DB::disableQueryLog();
        }

        // No exception, returns the payment as-is.
        $this->assertEquals(PaymentStatus::PAID, $result->status);
        $this->assertCount(3, $reads);
        $this->assertStringContainsString('from payments', $reads[0]);
        $this->assertStringContainsString('from tenants', $reads[1]);
        $this->assertStringContainsString('tenant_id', $reads[2]);
    }

    public function test_upload_proof_only_allowed_for_bank_transfer(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::COD, PaymentStatus::AWAITING_CONFIRMATION);

        $user = User::factory()->create(['tenant_id' => $this->tenantId]);
        $file = UploadedFile::fake()->image('proof.jpg');

        $this->expectException(\InvalidArgumentException::class);
        $this->paymentService->uploadProof($payment->id, (int) $user->id, $file);
    }

    public function test_upload_proof_only_when_awaiting_confirmation(): void
    {
        $order = $this->createOrder('50.00');
        $payment = $this->createPayment($order, PaymentGatewayProvider::BANK_TRANSFER, PaymentStatus::PAID);

        $user = User::factory()->create(['tenant_id' => $this->tenantId]);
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
