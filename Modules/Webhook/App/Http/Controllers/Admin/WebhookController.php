<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Webhook\App\Contracts\WebhookServiceInterface;
use Modules\Webhook\App\Http\Requests\Admin\Webhook\BlockWebhookRequest;
use Modules\Webhook\App\Http\Requests\Admin\Webhook\ListWebhooksRequest;
use Modules\Webhook\App\Http\Resources\Admin\Webhook\AdminWebhookCollection;
use Modules\Webhook\App\Http\Resources\Admin\Webhook\AdminWebhookDeliveryCollection;
use Modules\Webhook\App\Http\Resources\Admin\Webhook\AdminWebhookDeliveryResource;
use Modules\Webhook\App\Http\Resources\Admin\Webhook\AdminWebhookResource;

final class WebhookController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly WebhookServiceInterface $service)
    {
        $this->middleware('auth:admin-api');
        $this->middleware('permission:webhook-deliveries.show')->only(['index', 'deliveries', 'delivery', 'metrics', 'events']);
        $this->middleware('permission:webhooks.block')->only('block');
        $this->middleware('permission:webhooks.unblock')->only('unblock');
    }

    public function index(ListWebhooksRequest $request): JsonResponse
    {
        return $this->successResponse(new AdminWebhookCollection(
            $this->service->listForAdmin($request->filters(), (int) $request->integer('per_page', 15)),
        ));
    }

    public function events(): JsonResponse
    {
        return $this->successResponse($this->service->eventCatalog());
    }

    public function metrics(ListWebhooksRequest $request): JsonResponse
    {
        $tenantId = $request->integer('tenantId');

        return $this->successResponse($this->service->metricsForAdmin($tenantId > 0 ? $tenantId : null));
    }

    public function deliveries(ListWebhooksRequest $request): JsonResponse
    {
        return $this->successResponse(new AdminWebhookDeliveryCollection(
            $this->service->listDeliveriesForAdmin($request->filters(), (int) $request->integer('per_page', 15)),
        ));
    }

    public function delivery(int $webhook, string $delivery): JsonResponse
    {
        $found = $this->service->findDeliveryForAdmin($webhook, $delivery);

        return $found
            ? $this->successResponse(new AdminWebhookDeliveryResource($found))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function block(BlockWebhookRequest $request, int $webhook): JsonResponse
    {
        $blocked = $this->service->blockForAdmin($webhook, Auth::guard('admin-api')->user(), (string) $request->validated('reason'));

        return $blocked
            ? $this->successResponse(new AdminWebhookResource($blocked), __('webhook::app.blocked'))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }

    public function unblock(int $webhook): JsonResponse
    {
        $unblocked = $this->service->unblockForAdmin($webhook);

        return $unblocked
            ? $this->successResponse(new AdminWebhookResource($unblocked), __('webhook::app.unblocked'))
            : $this->errorResponse([], __('webhook::app.not-found'), 404);
    }
}
