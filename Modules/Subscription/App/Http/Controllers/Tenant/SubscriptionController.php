<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\BillingActionRequest;
use Modules\Subscription\App\Http\Resources\BillingInvoiceCollection;
use Modules\Subscription\App\Http\Resources\BillingInvoiceResource;
use Modules\Subscription\App\Http\Resources\PlanResource;
use Modules\Subscription\App\Http\Resources\SubscriptionResource;
use Modules\Subscription\App\Repositories\SubscriptionPaymentSessionRepository;
use Modules\Subscription\App\Services\AutomaticSubscriptionRenewal;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SubscriptionController extends BillingController
{
    public function __construct(private readonly SubscriptionServiceInterface $service)
    {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:subscriptions.show')->only(['show', 'plans', 'invoices', 'invoice', 'paymentReturn', 'receipt', 'automaticRenewal']);
        $this->middleware('tenantPermission:subscriptions.manage')->only(['enroll', 'quote', 'change', 'testPayment', 'paymentSession', 'earlyRenewal', 'updateAutomaticRenewal', 'cancel', 'cancelScheduledChange']);
    }

    private function tenantId(): int
    {
        return app(TenantContextInterface::class)->id() ?? throw new ModelNotFoundException;
    }

    public function show(): JsonResponse
    {
        return $this->execute(function () {
            $data = $this->service->overview($this->tenantId());
            if ($data['subscription']) {
                $data['subscription'] = new SubscriptionResource($data['subscription']);
            }

            return $data;
        });
    }

    public function plans(Request $request): JsonResponse
    {
        return $this->execute(fn () => $this->planPage($this->service->planPage(
            true, $this->planFilters($request), max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20),
        ), PlanResource::class));
    }

    public function enroll(BillingActionRequest $request): JsonResponse
    {
        return $this->execute(fn () => new SubscriptionResource($this->service->enroll($this->tenantId(), (int) $request->validated('plan_id'))), 201);
    }

    public function quote(BillingActionRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->service->quote($this->tenantId(), (int) $request->validated('plan_id')));
    }

    public function change(BillingActionRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->service->requestChange($this->tenantId(), $request->validated('quote_id'), $request->validated('idempotency_key')));
    }

    public function automaticRenewal(AutomaticSubscriptionRenewal $renewal): JsonResponse
    {
        return $this->execute(fn () => $renewal->state($this->tenantId()))->header('Cache-Control', 'private, no-store');
    }

    public function updateAutomaticRenewal(BillingActionRequest $request, AutomaticSubscriptionRenewal $renewal): JsonResponse
    {
        return $this->execute(fn () => $renewal->update($this->tenantId(), (int) Auth::guard('tenant-api')->id(),
            $request->boolean('enabled'), $request->integer('invoice_id') ?: null));
    }

    public function receipt(int $id): StreamedResponse
    {
        $invoice = $this->service->invoice($this->tenantId(), $id);
        abort_unless($invoice->status === BillingInvoiceStatus::PAID && ! $invoice->is_test, 404);

        return response()->streamDownload(function () use ($invoice): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['number', 'currency', 'subtotal', 'discount', 'tax', 'total', 'paid_at', 'payment_reference'], ',', '"', '');
            fputcsv($stream, [$invoice->number, $invoice->currency_code,
                \Modules\BaseModule\App\Support\ExportMoney::format($invoice->subtotal),
                \Modules\BaseModule\App\Support\ExportMoney::format($invoice->request_snapshot['discount_total'] ?? '0.00'),
                \Modules\BaseModule\App\Support\ExportMoney::format($invoice->tax_total),
                \Modules\BaseModule\App\Support\ExportMoney::format($invoice->total),
                $invoice->paid_at?->toIso8601String(), $invoice->payment_reference], ',', '"', '');
            fclose($stream);
        }, $invoice->number.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function earlyRenewal(): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceResource($this->service->earlyRenewal($this->tenantId())));
    }

    public function invoices(Request $request): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceCollection($this->service->invoices($this->tenantId(), ApiPagination::limit($request->query('per_page'), 20))));
    }

    public function invoice(int $id): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceResource($this->service->invoice($this->tenantId(), $id)));
    }

    public function testPayment(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceResource($this->service->testPayment($this->tenantId(), $id, $request->validated('event_id'), (bool) $request->validated('succeeded'))));
    }

    public function paymentSession(Request $request, int $id, LiveSubscriptionPaymentInterface $payments): JsonResponse
    {
        return $this->execute(fn () => $payments->createSession($this->tenantId(), $id, $request->user('tenant-api')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function paymentReturn(string $reference, SubscriptionPaymentSessionRepository $sessions): JsonResponse
    {
        return $this->execute(function () use ($reference, $sessions): BillingInvoiceResource {
            $tenantId = $this->tenantId();
            $session = $sessions->findByPublicId($tenantId, $reference);

            return new BillingInvoiceResource($this->service->invoice($tenantId, (int) $session->invoice_id));
        })->header('Cache-Control', 'private, no-store');
    }

    public function cancel(BillingActionRequest $request): JsonResponse
    {
        return $this->execute(fn () => new SubscriptionResource($this->service->cancel($this->tenantId(), (bool) $request->validated('cancel_at_period_end'))));
    }

    public function cancelScheduledChange(): JsonResponse
    {
        return $this->execute(fn () => new SubscriptionResource($this->service->cancelScheduledChange($this->tenantId())));
    }
}
