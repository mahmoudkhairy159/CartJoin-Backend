<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Http\Requests\Admin\FlashSale\ModerateFlashSaleRequest;
use Modules\FlashSale\App\Http\Requests\Admin\FlashSale\UpdateFlashSaleRequest;
use Modules\FlashSale\App\resources\Admin\FlashSale\FlashSaleCollection;
use Modules\FlashSale\App\resources\Admin\FlashSale\FlashSaleResource;

class FlashSaleController extends BaseController
{
    public function __construct(
        protected FlashSaleServiceInterface $flashSaleService
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:flash-sales.show')->only(['index', 'show']);
        $this->middleware('permission:flash-sales.update')->only(['update']);
        $this->middleware('permission:flash-sales.moderate')->only(['moderate']);
    }

    protected function getService(): FlashSaleServiceInterface
    {
        return $this->flashSaleService;
    }

    protected function resourceClass(): string
    {
        return FlashSaleResource::class;
    }

    protected function collectionClass(): string
    {
        return FlashSaleCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'tenantId', 'status', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return ['tenant', 'translations'];
    }

    protected function indexWithCount(): array
    {
        return ['products'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'products', 'translations'];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateFlashSaleRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function moderate(ModerateFlashSaleRequest $request, int $id): JsonResponse
    {
        try {
            $row = $this->flashSaleService->moderate($id, $request->validated('action'), $request->validated('reason'));

            return $this->successResponse(new FlashSaleResource($row));
        } catch (\Exception $exception) {
            return $this->handleNotFoundException($exception);
        }
    }
}
