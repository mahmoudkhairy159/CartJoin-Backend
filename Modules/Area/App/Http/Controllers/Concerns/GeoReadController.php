<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Concerns;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Core\App\Services\ReferenceDataCache;

/**
 * Shared read-only geography controller for the Tenant, Vendor and User surfaces.
 *
 * Those three surfaces expose the same public contract over the same
 * platform-wide reference data — only the guard, the API Resource classes and
 * the selected columns differ. Before this base class each surface carried its
 * own byte-identical copy of index/show/getByCountryId/getByStateId (nine
 * controllers, ~700 duplicated lines), so a fix to one surface silently drifted
 * from the other two. Subclasses now supply configuration only.
 *
 * Admin is intentionally NOT built on this class: it is a full CRUD + export
 * surface and already extends BaseModule's BaseController.
 */
abstract class GeoReadController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct()
    {
        $this->guard = $this->guardName();

        Auth::setDefaultDriver($this->guard);

        if ($this->requiresAuthentication()) {
            $this->middleware('auth:'.$this->guard);
        }
    }

    /**
     * The auth guard this surface runs under (e.g. 'tenant-api').
     */
    abstract protected function guardName(): string;

    /**
     * The service this surface reads through.
     */
    abstract protected function geoService(): BaseServiceInterface;

    /**
     * Detail resource class used by show().
     */
    abstract protected function resourceClass(): string;

    /**
     * Collection class used by every list endpoint.
     */
    abstract protected function collectionClass(): string;

    /**
     * Columns selected for list endpoints.
     *
     * @return array<int, string>
     */
    abstract protected function listSelected(): array;

    /**
     * Message returned when the requested record does not exist or is inactive.
     */
    abstract protected function notFoundMessage(): string;

    /**
     * Public surfaces (user-api) are unauthenticated; tenant/vendor are not.
     */
    protected function requiresAuthentication(): bool
    {
        return true;
    }

    /**
     * Relations eager-loaded on every read.
     *
     * @return array<int, string>
     */
    protected function listWith(): array
    {
        return ['translations'];
    }

    /**
     * Base filters for list endpoints. These surfaces only ever expose active
     * reference data, so `isActive` is pinned here rather than read from input.
     *
     * @return array<string, mixed>
     */
    protected function listFilters(Request $request): array
    {
        return array_merge($request->only(['search']), ['isActive' => 1]);
    }

    protected function perPage(Request $request): int
    {
        return (int) $request->get('per_page', config('app.pagination.per_page'));
    }

    /**
     * Build the surface's collection response from a paginator.
     */
    protected function collectionResponse(mixed $data): JsonResponse
    {
        $collection = $this->collectionClass();

        return $this->successResponse(new $collection($data));
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $filters = $this->listFilters($request);
            $perPage = $this->perPage($request);
            $load = fn (): LengthAwarePaginator => $this->geoService()->getAll(
                $filters,
                with: $this->listWith(),
                selected: $this->listSelected(),
                perPage: $perPage,
            );
            $data = $filters === ['isActive' => 1] && $request->integer('page', 1) === 1
                && $perPage > 0 && $perPage <= 100
                ? app(ReferenceDataCache::class)->remember('geography', null, static::class.':'.$perPage, $load)
                : $load();

            return $this->collectionResponse($data);
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $record = $this->geoService()->findOneById($id, with: $this->listWith());

            // The tenant guard bypasses App\Scopes\ActiveScope, so an inactive
            // record would otherwise be readable via show() even though it can
            // never appear in index(). Pin the same active-only contract here.
            if (! $this->isActive($record)) {
                return $this->errorResponse([], $this->notFoundMessage(), 404);
            }

            $resource = $this->resourceClass();

            return $this->successResponse(new $resource($record));
        } catch (\Exception $e) {
            return $this->errorResponse([], $this->notFoundMessage(), 404);
        }
    }

    private function isActive(Model $record): bool
    {
        return (int) ($record->is_active ?? 1) === 1;
    }
}
