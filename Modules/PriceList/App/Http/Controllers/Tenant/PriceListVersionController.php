<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Contracts\PriceListVersionServiceInterface;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\IndexPriceListDraftItemsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\IndexPriceListVersionsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\PriceListRevisionRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\PriceListVersionOptionsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\PublishPriceListDraftRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\StorePriceListDraftRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\SyncPriceListDraftItemsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\UpdatePriceListDraftRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\VersionRevisionRequest;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListVersionResource;
use Modules\PriceList\App\resources\Tenant\PriceListItem\PriceListTierResource;

final class PriceListVersionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly PriceListVersionServiceInterface $versions)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:price_lists.show')->only(['index', 'items', 'options']);
        $this->middleware('tenantPermission:price_lists.create')->only('create');
        $this->middleware('tenantPermission:price_lists.update')->only(['open', 'update']);
        $this->middleware('tenantPermission:price_lists.manage_items')->only(['sync', 'remove']);
        $this->middleware('tenantPermission:price_lists.publish')->only(['publish', 'rollback', 'cancel']);
    }

    public function index(IndexPriceListVersionsRequest $request, int $id): JsonResponse
    {
        $history = $this->versions->history(
            $id,
            $request->perPage(),
        );

        return $this->successResponse([
            ...$history,
            'draft' => $history['draft'] ? new PriceListVersionResource($history['draft']) : null,
            'versions' => PriceListVersionResource::collection($history['versions']->getCollection()),
            'pagination' => ApiPagination::metadata($history['versions']),
        ]);
    }

    public function options(PriceListVersionOptionsRequest $request, int $id): JsonResponse
    {
        return $this->successResponse($this->versions->options(
            $id,
            $request->perPage(),
            $request->searchTerm(),
        ));
    }

    public function create(StorePriceListDraftRequest $request): JsonResponse
    {
        return $this->write(fn () => new PriceListVersionResource($this->versions->createDraft($request->validated())), 201);
    }

    public function open(PriceListRevisionRequest $request, int $id): JsonResponse
    {
        return $this->write(fn () => new PriceListVersionResource($this->versions->openDraft($id, $request->expectedRevision())));
    }

    public function update(UpdatePriceListDraftRequest $request, int $id): JsonResponse
    {
        return $this->write(fn () => ['revision' => $this->versions->updateDraft($id, $request->expectedRevision(), $request->validated())]);
    }

    public function items(IndexPriceListDraftItemsRequest $request, int $id): JsonResponse
    {
        $result = $this->versions->draftItems($id, $request->perPage());
        $page = $result->items;

        return $this->successResponse([
            'revision' => $result->revision,
            'page' => [
                'data' => PriceListTierResource::collection($page->getCollection()),
                'pagination' => ApiPagination::metadata($page),
            ],
        ]);
    }

    public function sync(SyncPriceListDraftItemsRequest $request, int $id): JsonResponse
    {
        return $this->write(fn () => ['revision' => $this->versions->upsertItems($id, $request->expectedRevision(), $request->validated('items'))]);
    }

    public function remove(VersionRevisionRequest $request, int $id, int $item): JsonResponse
    {
        return $this->write(fn () => ['revision' => $this->versions->deleteItem($id, $item, $request->expectedRevision())]);
    }

    public function publish(PublishPriceListDraftRequest $request, int $id): JsonResponse
    {
        return $this->write(fn () => new PriceListVersionResource($this->versions->publish($id, $request->expectedRevision(), $request->activation())));
    }

    public function rollback(VersionRevisionRequest $request, int $id, int $version): JsonResponse
    {
        return $this->write(fn () => new PriceListVersionResource($this->versions->rollback($id, $version, $request->expectedRevision())), 201);
    }

    public function cancel(VersionRevisionRequest $request, int $id, int $version): JsonResponse
    {
        return $this->write(fn () => new PriceListVersionResource($this->versions->cancel($id, $version, $request->expectedRevision())));
    }

    private function write(callable $operation, int $status = 200): JsonResponse
    {
        try {
            return $this->successResponse($operation(), statusCode: $status);
        } catch (PriceListRevisionConflict $e) {
            return response()->json([
                'data' => ['current_revision' => $e->currentRevision],
                'success' => false,
                'message' => $e->getMessage(),
                'statusCode' => 409,
            ], 409);
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), __('basemodule::app.validation-error-message'), 422);
        }
    }
}
