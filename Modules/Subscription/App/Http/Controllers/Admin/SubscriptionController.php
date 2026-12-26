<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\Admin\ListInvoicesRequest;
use Modules\Subscription\App\Http\Requests\Admin\ListPlansRequest;
use Modules\Subscription\App\Http\Requests\Admin\StorePlanRequest;
use Modules\Subscription\App\Http\Requests\BillingActionRequest;
use Modules\Subscription\App\Http\Resources\BillingInvoiceCollection;
use Modules\Subscription\App\Http\Resources\BillingInvoiceResource;
use Modules\Subscription\App\Http\Resources\PlanResource;
use Modules\Subscription\App\Http\Resources\SubscriptionResource;

final class SubscriptionController extends BillingController
{
    public function __construct(private readonly SubscriptionServiceInterface $service)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:subscriptions.show')->only(['plans', 'featureCatalog', 'previewPlan', 'show', 'invoices', 'invoice']);
        $this->middleware('permission:subscriptions.manage')->only(['createPlan', 'retirePlan', 'editDraft', 'publishDraft', 'enroll', 'quote', 'change', 'testPayment', 'cancel', 'cancelScheduledChange', 'reconcile', 'voidInvoice']);
        $this->middleware('permission:subscriptions.finance')->only(['reconcilePayment']);
    }

    public function plans(ListPlansRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->planPage($this->service->planPage(
            (bool) $request->validated('acquirable', false), $request->filters(), $request->page(), $request->perPage(),
        ), PlanResource::class));
    }

    public function createPlan(StorePlanRequest $request): JsonResponse
    {
        return $this->execute(fn () => new PlanResource($this->service->createPlan($request->validated())), 201);
    }

    public function editDraft(StorePlanRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new PlanResource($this->service->editDraft($id, $request->validated())));
    }

    public function previewPlan(int $id): JsonResponse
    {
        return $this->execute(fn () => new PlanResource($this->service->planPreview($id)));
    }

    public function publishDraft(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new PlanResource($this->service->publishDraft($id, $request->validated('draft_revision'))));
    }

    public function featureCatalog(): JsonResponse
    {
        return $this->execute(fn () => $this->service->featureCatalog());
    }

    public function retirePlan(int $id): JsonResponse
    {
        return $this->execute(function () use ($id) {
            $this->service->retirePlan($id);

            return null;
        });
    }

    public function show(int $tenantId): JsonResponse
    {
        return $this->execute(function () use ($tenantId) {
            $data = $this->service->overview($tenantId, includeFeatureAccess: true);
            if ($data['subscription']) {
                $data['subscription'] = new SubscriptionResource($data['subscription']);
            }

            return $data;
        });
    }

    public function enroll(BillingActionRequest $request, int $tenantId): JsonResponse
    {
        return $this->execute(fn () => new SubscriptionResource($this->service->enroll($tenantId, (int) $request->validated('plan_id'))), 201);
    }

    public function quote(BillingActionRequest $request, int $tenantId): JsonResponse
    {
        return $this->execute(fn () => $this->service->quote($tenantId, (int) $request->validated('plan_id')));
    }

    public function change(BillingActionRequest $request, int $tenantId): JsonResponse
    {
        return $this->execute(fn () => $this->service->requestChange($tenantId, $request->validated('quote_id'), $request->validated('idempotency_key')));
    }

    public function invoices(ListInvoicesRequest $request, int $tenantId): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceCollection($this->service->invoices($tenantId, $request->perPage())));
    }

    public function invoice(int $tenantId, int $id): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceResource($this->service->invoice($tenantId, $id)));
    }

    public function testPayment(BillingActionRequest $request, int $tenantId, int $id): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceResource($this->service->testPayment($tenantId, $id, $request->validated('event_id'), (bool) $request->validated('succeeded'))));
    }

    public function cancel(BillingActionRequest $request, int $tenantId): JsonResponse
    {
        return $this->execute(fn () => new SubscriptionResource($this->service->cancel($tenantId, (bool) $request->validated('cancel_at_period_end'))));
    }

    public function reconcile(int $tenantId, int $id): JsonResponse
    {
        return $this->execute(function () use ($tenantId, $id): SubscriptionResource {
            $invoice = $this->service->invoice($tenantId, $id);
            if (! $invoice->is_test) {
                abort_unless(Auth::guard('admin-api')->user()?->hasPermission('subscriptions.finance'), 403);
            }

            return new SubscriptionResource($this->service->reconcilePaidInvoice($tenantId, $id));
        });
    }

    public function reconcilePayment(int $tenantId, int $id, LiveSubscriptionPaymentInterface $payments): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceResource($payments->reconcile($tenantId, $id)));
    }

    public function voidInvoice(BillingActionRequest $request, int $tenantId, int $id): JsonResponse
    {
        return $this->execute(fn () => new BillingInvoiceResource($this->service->voidInvoice($tenantId, $id, $request->validated('reason'))));
    }

    public function cancelScheduledChange(int $tenantId): JsonResponse
    {
        return $this->execute(fn () => new SubscriptionResource($this->service->cancelScheduledChange($tenantId)));
    }
}
