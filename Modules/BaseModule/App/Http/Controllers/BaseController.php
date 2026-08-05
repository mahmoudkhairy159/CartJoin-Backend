<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

abstract class BaseController extends Controller
{
    use ApiResponseTrait;

    /**
     * Supply the service backing this controller's CRUD actions.
     */
    abstract protected function getService(): BaseServiceInterface;

    /**
     * Resource class for a single record (e.g. AdminResource::class).
     */
    abstract protected function resourceClass(): string;

    /**
     * Collection class for paginated lists (e.g. AdminCollection::class).
     */
    abstract protected function collectionClass(): string;

    // ---------------------------------------------------------------------
    // Overridable hooks (empty / sensible defaults)
    // ---------------------------------------------------------------------

    protected function indexFilters(Request $request): array
    {
        return $request->only([
            'search',
            'status',
            'blocked',
            'tenantId',
            'verified',
            'createdBetween',
            'createdBy',
            'updatedBy',
            'deletedBy',
        ]);
    }

    protected function indexWith(): array
    {
        return ['tenant'];
    }

    protected function indexSelected(): array
    {
        return [];
    }

    protected function indexWithCount(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return ['tenant'];
    }

    protected function showSelected(): array
    {
        return [];
    }

    protected function showWithCount(): array
    {
        return [];
    }

    protected function createdMessage(): string
    {
        return __('basemodule::app.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('basemodule::app.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('basemodule::app.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('basemodule::app.not-found');
    }

    // ---------------------------------------------------------------------
    // Shared CRUD action bodies
    // ---------------------------------------------------------------------

    /**
     * Paginated list. Concrete controllers delegate from their index() method.
     */
    protected function handleIndex(Request $request): JsonResponse
    {
        try {
            $data = $this->getService()->getAll(
                filters: $this->indexFilters($request),
                with: $this->indexWith(),
                selected: $this->indexSelected(),
                withCount: $this->indexWithCount(),
                perPage: (int) $request->get('per_page', 10),
            );

            $collectionClass = $this->collectionClass();

            return $this->successResponse(new $collectionClass($data));
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Single record. Concrete controllers delegate from their show() method.
     */
    protected function handleShow(int $id): JsonResponse
    {
        try {
            $data = $this->getService()->findOneById(
                $id,
                $this->showWith(),
                $this->showSelected(),
                $this->showWithCount(),
            );

            $resourceClass = $this->resourceClass();

            return $this->successResponse(new $resourceClass($data));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Create. Concrete controllers delegate from their typed store() method.
     */
    protected function handleStore(Request $request): JsonResponse
    {
        try {
            $this->getService()->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Update. Concrete controllers delegate from their typed update() method.
     */
    protected function handleUpdate(Request $request, int $id): JsonResponse
    {
        try {
            $this->getService()->updateOne($request->validated(), $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Delete. Concrete controllers delegate from their destroy() method.
     */
    protected function handleDestroy(int $id): JsonResponse
    {
        try {
            $this->getService()->deleteOne($id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Build the filters array for an export from the current request.
     * Override to whitelist specific keys.
     */
    protected function exportFilters(Request $request): array
    {
        return $request->all();
    }

    /**
     * Export. Returns either a file download or a JSON error/success payload.
     */
    protected function handleExport(int $chunkSize = 1000): JsonResponse|BinaryFileResponse
    {
        try {
            $result = $this->getService()->export(
                $this->exportFilters(request()),
                $chunkSize,
            );

            return $this->handleExportResult($result);
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Normalize an export/import service result into a response.
     * Non-array results are the file download response and returned as-is.
     */
    protected function handleExportResult(mixed $result): JsonResponse|BinaryFileResponse
    {
        if (! is_array($result)) {
            return $result;
        }

        return $this->handleImportResult($result);
    }

    /**
     * Normalize an import service result into a response.
     */
    protected function handleImportResult(array $result): JsonResponse
    {
        if (! $result['success']) {
            return $this->errorResponse(
                $result['errors'] ?? [],
                $result['message'],
                400,
            );
        }

        return $this->successResponse(
            $result['data'] ?? null,
            $result['message'] ?? '',
        );
    }

    // ---------------------------------------------------------------------
    // Exception helpers (callable from concrete controllers)
    // ---------------------------------------------------------------------

    protected function internalServerErrorResponse(Exception $e): JsonResponse
    {
        return $this->errorResponse(
            [$e->getMessage()],
            __('basemodule::app.something-went-wrong'),
            500,
        );
    }

    protected function handleNotFoundException(Exception $e): JsonResponse
    {
        // Repositories that use findOrFail() surface ModelNotFoundException, whose
        // message ("No query results for model [...]") does not contain "not found";
        // without this branch those actions returned 500 instead of 404.
        if ($e instanceof ModelNotFoundException
            || str_contains(strtolower($e->getMessage()), 'not found')) {
            return $this->errorResponse(
                [],
                $this->notFoundMessage(),
                404,
            );
        }

        return $this->internalServerErrorResponse($e);
    }
}
