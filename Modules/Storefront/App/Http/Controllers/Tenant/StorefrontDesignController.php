<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Enums\StorefrontPublicationScope;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\StorefrontDesignRevisionRequest;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\UpdateStorefrontDesignRequest;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\UploadStorefrontDesignAssetRequest;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class StorefrontDesignController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly StorefrontDesignServiceInterface $designService,
        private readonly TenantContextInterface $tenantContext,
    ) {}

    public function show(): JsonResponse
    {
        return $this->respond(fn (int $tenantId) => $this->designService->editor($tenantId));
    }

    public function update(UpdateStorefrontDesignRequest $request): JsonResponse
    {
        return $this->respond(fn (int $tenantId) => $this->designService->saveDraft(
            $tenantId,
            $request->integer('revision'),
            $request->validated('design'),
        ));
    }

    public function uploadAsset(UploadStorefrontDesignAssetRequest $request): JsonResponse
    {
        return $this->respond(fn (int $tenantId) => $this->designService->uploadAsset(
            $tenantId,
            $request->string('asset')->toString(),
            $request->file('file'),
        ));
    }

    public function publish(StorefrontDesignRevisionRequest $request): JsonResponse
    {
        return $this->respond(fn (int $tenantId) => $this->designService->publish($tenantId, $request->integer('revision')));
    }

    public function reset(StorefrontDesignRevisionRequest $request): JsonResponse
    {
        return $this->respond(fn (int $tenantId) => $this->designService->resetDraft($tenantId, $request->integer('revision')));
    }

    public function revisions(): JsonResponse
    {
        return $this->respond(fn (int $tenantId) => $this->designService->revisions($tenantId, StorefrontPublicationScope::DESIGN));
    }

    public function restore(StorefrontDesignRevisionRequest $request, int $publication): JsonResponse
    {
        return $this->respond(fn (int $tenantId) => $this->designService->restoreRevision(
            $tenantId, $request->integer('revision'), $publication, StorefrontPublicationScope::DESIGN,
        ));
    }

    private function respond(callable $action): JsonResponse
    {
        $tenantId = $this->tenantContext->id();
        if ($tenantId === null) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        try {
            $response = $this->successResponse($action($tenantId));
        } catch (ConflictHttpException $exception) {
            $response = $this->errorResponse([], $exception->getMessage(), 409);
        } catch (ValidationException $exception) {
            $response = $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        } catch (ModelNotFoundException) {
            $response = $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        return $response->header('Cache-Control', 'no-store, private');
    }
}
