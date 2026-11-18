<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Shared;

use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Shipping\App\Contracts\PackingManifestServiceInterface;
use Modules\Shipping\App\Exceptions\PackingManifestConflict;
use Modules\Shipping\App\Http\Requests\Shared\PackingManifestRequest;
use Modules\Shipping\App\Http\Resources\Shared\PackingManifestResource;

abstract class PackingManifestController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'tenant-api';

    public function __construct(private readonly PackingManifestServiceInterface $packing)
    {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $prefix = match ($this->guard) {
            'admin-api' => 'permission:', 'tenant-api' => 'tenantPermission:', default => 'vendorPermission:',
        };
        $key = $this->guard === 'vendor-api' ? 'vendor.shipments.' : 'shipments.';
        $this->middleware($prefix.$key.'retry-fulfillment')->only(['retryProjection']);
        $this->middleware($prefix.$key.'confirm-physical')->only(['confirmPhysical']);
        $this->middleware($prefix.$key.'show')->only(['state', 'events']);
        $this->middleware($prefix.$key.'fulfillment')->only(['save', 'seal', 'reopen', 'voidParcel']);
    }

    public function state(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->state($order));
    }

    public function events(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->events($order, (int) ($request->validated()['before_id'] ?? 0) ?: null));
    }

    public function retryProjection(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->retryProjection($order, $request->validated()));
    }

    public function confirmPhysical(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->confirmPhysical($order, $request->validated()));
    }

    public function save(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->save($order, $request->validated()));
    }

    public function seal(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->seal($order, $request->validated()));
    }

    public function reopen(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->reopen($order, $request->validated()));
    }

    public function voidParcel(PackingManifestRequest $request, int $order): JsonResponse
    {
        return $this->respond(fn () => $this->packing->voidParcel($order, $request->validated()));
    }

    private function respond(Closure $action): JsonResponse
    {
        try {
            return $this->successResponse(new PackingManifestResource($action()), __('shipping::app.fulfillment.result'));
        } catch (PackingManifestConflict $error) {
            return $this->errorResponse([], $error->getMessage(), 409);
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        } catch (AuthorizationException) {
            return $this->errorResponse([], __('basemodule::app.unauthorized'), 403);
        }
    }
}
