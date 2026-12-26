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
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\ListWebhooksRequest;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\RotateWebhookSecretRequest;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\StoreWebhookRequest;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\TestWebhookRequest;
use Modules\Webhook\App\Http\Requests\Tenant\Webhook\UpdateWebhookRequest;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookCollection;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookDeliveryCollection;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookDeliveryResource;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookResource;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\WebhookReconciliationCollection;

final class WebhookController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly WebhookServiceInterface $service)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:webhooks.show')->only('index');
        $this->middleware('tenantPermission:webhooks.create')->only('store');
        $this->middleware('tenantPermission:webhooks.update')->only(['update', 'rotateSecret', 'revokePreviousSecret']);
        $this->middleware('tenantPermission:webhooks.destroy')->only('destroy');
        $this->middleware('tenantPermission:webhooks.test')->only('test');
        $this->middleware('tenantPermission:webhook-deliveries.show')->only(['deliveries', 'delivery', 'metrics', 'reconciliation']);
        $this->middleware('tenantPermission:webhook-deliveries.retry')->only('retry');
    }

    public function index(ListWebhooksRequest $request): JsonResponse
    {
        return $this->successResponse(new TenantWebhookCollection(
            $this->service->listForTenant($this->tenantId(), $request->filters(), (int) $request->integer('per_page', 15)),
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
        $this->authorizeAny(['webhooks.show', 'webhooks.update']);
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
        $rotated = $this->service->rotateSecretForTenant($this->tenantId(), $webhook, (int) $request->validated('overlap_hours', 0));

        return $rotated
            ? $this->successResponse(['webhook' => new TenantWebhookResource($rotated['webhook']), 'secret' => $rotated['secret']], __('webhook::app.secret-rotated'))
                ->header('Cache-Control', 'private, no-store')
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function revokePreviousSecret(int $webhook): JsonResponse
    {
        $updated = $this->service->revokePreviousSecretForTenant($this->tenantId(), $webhook);

        return $updated
            ? $this->successResponse(new TenantWebhookResource($updated))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function test(TestWebhookRequest $request, int $webhook): JsonResponse
    {
        $delivery = $this->service->sendTestForTenant($this->tenantId(), $webhook, $request->validated('event'));

        return $delivery
            ? $this->successResponse(new TenantWebhookDeliveryResource($delivery), __('webhook::app.test-queued'), 202)
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function events(): JsonResponse
    {
        $this->authorizeAny(['webhooks.show', 'webhooks.create', 'webhooks.update', 'webhook-deliveries.show']);

        return $this->successResponse($this->service->eventCatalog());
    }

    private function authorizeAny(array $permissions): void
    {
        $actor = Auth::guard('tenant-api')->user();
        foreach ($permissions as $permission) {
            if ($actor?->hasPermission($permission)) {
                return;
            }
        }

        abort(403, __('basemodule::app.unauthorized'));
    }

    public function reconciliation(ListWebhooksRequest $request): JsonResponse
    {
        return $this->successResponse(new WebhookReconciliationCollection(
            $this->service->reconcileForTenant($this->tenantId(), (int) $request->integer('per_page', 15)),
        ));
    }

    public function metrics(int $webhook): JsonResponse
    {
        return $this->successResponse($this->service->metricsForTenant($this->tenantId(), $webhook));
    }

    public function deliveries(ListWebhooksRequest $request, int $webhook): JsonResponse
    {
        return $this->successResponse(new TenantWebhookDeliveryCollection(
            $this->service->listDeliveriesForTenant($this->tenantId(), $webhook, $request->filters(), (int) $request->integer('per_page', 15)),
        ));
    }

    public function delivery(int $webhook, string $delivery): JsonResponse
    {
        $found = $this->service->findDeliveryForTenant($this->tenantId(), $webhook, $delivery);

        return $found
            ? $this->successResponse(new TenantWebhookDeliveryResource($found))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function retry(Request $request, int $webhook, string $delivery): JsonResponse
    {
        $queued = $this->service->retryForTenant($this->tenantId(), $webhook, $delivery, Auth::guard('tenant-api')->user(), $request->header('Idempotency-Key'));

        return $queued
            ? $this->successResponse(new TenantWebhookDeliveryResource($queued), __('webhook::app.retry-queued'), 202)
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    private function tenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
