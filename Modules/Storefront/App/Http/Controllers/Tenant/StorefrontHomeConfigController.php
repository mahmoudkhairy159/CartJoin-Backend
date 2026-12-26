<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\resources\Tenant\Category\CategoryDropdownCollection;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Enums\StorefrontPublicationScope;
use Modules\Storefront\App\Http\Requests\Tenant\ListHomeCategoriesRequest;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\StorefrontDesignRevisionRequest;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\UpdateHomeConfigRequest;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\UpdateHomeDraftRequest;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The acting tenant's home-page layout (`home_config`) — REQ-073-002.
 *
 * A dedicated controller so the home-layout permission
 * (`storefront.home.manage`) can be granted independently of the broader
 * settings permission. Also exposes the category choices for that layout.
 */
class StorefrontHomeConfigController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected StorefrontSettingsServiceInterface $settingsService,
        private readonly StorefrontDesignServiceInterface $designService,
        private readonly StorefrontCompositionServiceInterface $composition,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:storefront.home.manage']);
    }

    protected function tenantId(): ?int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return $tenantId === null ? null : (int) $tenantId;
    }

    public function show(): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $settings = $this->settingsService->get($tenantId);

            return $this->successResponse([
                'home_config' => $settings->home_config,
            ]);
        } catch (Exception $exception) {
            report($exception);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }

    public function categories(ListHomeCategoriesRequest $request, CategoryServiceInterface $categoryService): JsonResponse
    {
        $tenantId = $this->tenantId();
        if ($tenantId === null) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        $search = $request->validated('search');
        $filters = ['tenantId' => $tenantId];
        if (is_string($search) && trim($search) !== '') {
            $filters['search'] = trim($search);
        }

        $categories = $categoryService->listForDropdown(
            $filters,
            ApiPagination::limit($request->validated('per_page'), 100),
        );

        return $this->successResponse(new CategoryDropdownCollection($categories));
    }

    public function update(UpdateHomeConfigRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $settings = $this->settingsService->update(
                ['home_config' => $request->validatedHomeConfig()],
                $tenantId,
            );

            return $this->successResponse(
                ['home_config' => $settings->home_config],
                __('storefront::app.home-config.updated-successfully'),
            );
        } catch (Exception $exception) {
            report($exception);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }

    public function editor(): JsonResponse
    {
        return $this->editorResponse(fn (int $tenantId) => $this->designService->homeEditor($tenantId));
    }

    public function draft(UpdateHomeDraftRequest $request): JsonResponse
    {
        return $this->editorResponse(fn (int $tenantId) => $this->designService->saveHomeDraft(
            $tenantId, $request->integer('revision'), $request->validated('home_config'),
        ));
    }

    public function preview(StorefrontDesignRevisionRequest $request): JsonResponse
    {
        return $this->editorResponse(fn (int $tenantId) => $this->composition->previewHomeLayout(
            $tenantId,
            app()->getLocale(),
            $this->designService->previewHomeDraft($tenantId, $request->integer('revision')),
        ));
    }

    public function publish(StorefrontDesignRevisionRequest $request): JsonResponse
    {
        return $this->editorResponse(fn (int $tenantId) => $this->designService->publishHome($tenantId, $request->integer('revision')));
    }

    public function revisions(): JsonResponse
    {
        return $this->editorResponse(fn (int $tenantId) => $this->designService->revisions($tenantId, StorefrontPublicationScope::HOME));
    }

    public function restore(StorefrontDesignRevisionRequest $request, int $publication): JsonResponse
    {
        return $this->editorResponse(fn (int $tenantId) => $this->designService->restoreRevision(
            $tenantId, $request->integer('revision'), $publication, StorefrontPublicationScope::HOME,
        ));
    }

    private function editorResponse(callable $action): JsonResponse
    {
        $tenantId = $this->tenantId();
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
