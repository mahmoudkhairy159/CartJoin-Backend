<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\BaseModule\App\Http\Requests\ResourceIndexRequest;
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

    public const MULTI_ID_FILTERS = [];

    /** Public list criteria only. Guard-owned filters are added after validation. */
    public const INDEX_FILTERS = [
        'search', 'status', 'blocked', 'tenantId', 'verified', 'createdBetween', 'createdBy', 'updatedBy', 'deletedBy',
    ];

    protected function indexFilters(Request $request): array
    {
        // Some legacy selectors reuse the index whitelist without paging.
        return $request instanceof ResourceIndexRequest ? $request->safe()->only(static::INDEX_FILTERS) : $request->only(static::INDEX_FILTERS);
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

    /**
     * Columns clients may pass as sortBy on this list.
     * Override in the resource controller to add domain columns.
     * Unknown or disallowed values fall back to created_at.
     *
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return ['id', 'created_at', 'updated_at'];
    }

    /**
     * Resolve a whitelisted sort column from the query string.
     * Accepts sortBy in camelCase or sort_by in snake_case.
     */
    protected function indexSortBy(Request $request): ?string
    {
        $raw = $request->query('sortBy', $request->query('sort_by'));
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $column = $this->normalizeSortColumn($raw);
        if ($column === null) {
            return null;
        }

        return in_array($column, $this->indexSortableColumns(), true) ? $column : null;
    }

    /**
     * Resolve sort direction from the query string.
     * Accepts sortDirection or sort_direction; anything other than asc/desc becomes desc.
     */
    protected function indexSortDirection(Request $request): string
    {
        $raw = $request->query('sortDirection', $request->query('sort_direction', 'desc'));
        $direction = is_string($raw) ? strtolower($raw) : 'desc';

        return in_array($direction, ['asc', 'desc'], true) ? $direction : 'desc';
    }

    protected function normalizeSortColumn(string $sortBy): ?string
    {
        $column = Str::snake($sortBy);

        if ($column === '' || preg_match('/^[a-z][a-z0-9_]*$/', $column) !== 1) {
            return null;
        }

        return $column;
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
    protected function handleIndex(ResourceIndexRequest $request): JsonResponse
    {
        try {
            $data = $this->getService()->getAll(
                filters: $this->indexFilters($request),
                with: $this->indexWith(),
                selected: $this->indexSelected(),
                sortBy: $this->indexSortBy($request),
                sortDirection: $this->indexSortDirection($request),
                withCount: $this->indexWithCount(),
                perPage: (int) $request->validated('per_page', 10),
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
    protected function handleShow(int|string $id): JsonResponse
    {
        try {
            $data = $this->getService()->findOneById(
                (int) $id,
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
    protected function handleUpdate(Request $request, int|string $id): JsonResponse
    {
        try {
            $this->getService()->updateOne($request->validated(), (int) $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Delete. Concrete controllers delegate from their destroy() method.
     */
    protected function handleDestroy(int|string $id): JsonResponse
    {
        try {
            $this->getService()->deleteOne((int) $id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Export. Returns either a file download or a JSON error/success payload.
     */
    protected function handleExport(array $filters, int $chunkSize = 1000): JsonResponse|BinaryFileResponse
    {
        try {
            $result = $this->getService()->export(
                $filters,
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
        if ($e instanceof AuthorizationException) {
            return $this->errorResponse([], __('basemodule::app.unauthorized'), 403);
        }
        // A service that rejects input raises ValidationException, which is a
        // 422 the caller can act on — not a server fault. Catching Exception
        // wholesale turned those into 500s with the real message buried in
        // `errors[]` (e.g. Category's nesting-depth rule). Rethrow and let the
        // framework render it.
        if ($e instanceof ValidationException || $e instanceof HttpResponseException) {
            throw $e;
        }

        $reference = (string) Str::uuid();
        Log::error('Unexpected administration API error.', [
            'reference' => $reference,
            'route' => request()->route()?->getName(),
            'exception_type' => $e::class,
        ]);

        return $this->errorResponse(
            [],
            __('basemodule::app.something-went-wrong'),
            500,
        )->header('X-Error-Reference', $reference);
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
