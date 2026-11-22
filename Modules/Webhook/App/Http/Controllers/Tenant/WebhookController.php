<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Webhook\App\Contracts\WebhookServiceInterface;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\RotateWebhookSecretRequest;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\StoreWebhookRequest;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\TestWebhookRequest;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\UpdateWebhookRequest;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookCollection;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookDeliveryCollection;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookDeliveryResource;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookResource;

final class WebhookController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly WebhookServiceInterface $service)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:webhooks.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:webhooks.create')->only('store');
        $this->middleware('tenantPermission:webhooks.update')->only(['update', 'rotateSecret']);
        $this->middleware('tenantPermission:webhooks.destroy')->only('destroy');
        $this->middleware('tenantPermission:webhooks.test')->only('test');
        $this->middleware('tenantPermission:webhook-deliveries.show')->only(['deliveries', 'delivery']);
        $this->middleware('tenantPermission:webhook-deliveries.retry')->only('retry');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse(new TenantWebhookCollection(
            $this->service->listForTenant($this->tenantId(), $request->except('tenant_id'), (int) $request->integer('per_page', 15)),
        ));
    }

    public function store(StoreWebhookRequest $request): JsonResponse
    {
        $created = $this->service->createForTenant($this->tenantId(), $request->validated());

        return $this->successResponse([
            'webhook' => new TenantWebhookResource($created['webhook']),
            'secret' => $created['secret'],
        ], __('webhook::app.created'), 201)->header('Cache-Control', 'private, no-store');
    }

    public function show(int $webhook): JsonResponse
    {
        $found = $this->service->findForTenant($this->tenantId(), $webhook);

        return $found
            ? $this->successResponse(new TenantWebhookResource($found))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function update(UpdateWebhookRequest $request, int $webhook): JsonResponse
    {
        $updated = $this->service->updateForTenant($this->tenantId(), $webhook, $request->validated());

        return $updated
            ? $this->successResponse(new TenantWebhookResource($updated), __('webhook::app.updated'))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function destroy(int $webhook): JsonResponse
    {
        return $this->service->deleteForTenant($this->tenantId(), $webhook)
            ? $this->messageResponse(__('webhook::app.deleted'), true, 200)
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function rotateSecret(RotateWebhookSecretRequest $request, int $webhook): JsonResponse
    {
        $rotated = $this->service->rotateSecretForTenant($this->tenantId(), $webhook);

        return $rotated
            ? $this->successResponse(['webhook' => new TenantWebhookResource($rotated['webhook']), 'secret' => $rotated['secret']], __('webhook::app.secret-rotated'))
                ->header('Cache-Control', 'private, no-store')
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function test(TestWebhookRequest $request, int $webhook): JsonResponse
    {
        $delivery = $this->service->sendTestForTenant($this->tenantId(), $webhook);

        return $delivery
            ? $this->successResponse(new TenantWebhookDeliveryResource($delivery), __('webhook::app.test-queued'), 202)
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function deliveries(Request $request, int $webhook): JsonResponse
    {
        return $this->successResponse(new TenantWebhookDeliveryCollection(
            $this->service->listDeliveriesForTenant($this->tenantId(), $webhook, $request->except('tenant_id'), (int) $request->integer('per_page', 15)),
        ));
    }

    public function delivery(int $webhook, string $delivery): JsonResponse
    {
        $found = $this->service->findDeliveryForTenant($this->tenantId(), $webhook, $delivery);

        return $found
            ? $this->successResponse(new TenantWebhookDeliveryResource($found))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function retry(int $webhook, string $delivery): JsonResponse
    {
        $queued = $this->service->retryForTenant($this->tenantId(), $webhook, $delivery, Auth::guard('tenant-api')->user());

        return $queued
            ? $this->successResponse(new TenantWebhookDeliveryResource($queued), __('webhook::app.retry-queued'), 202)
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    private function tenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
