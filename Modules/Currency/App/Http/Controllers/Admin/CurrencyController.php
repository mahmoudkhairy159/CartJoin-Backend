<?php

declare(strict_types=1);

namespace Modules\Currency\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\Exceptions\CurrencyInUseException;
use Modules\Currency\App\Http\Requests\Admin\Currency\StoreCurrencyRequest;
use Modules\Currency\App\Http\Requests\Admin\Currency\UpdateCurrencyRequest;
use Modules\Currency\App\resources\Admin\Currency\CurrencyCollection;
use Modules\Currency\App\resources\Admin\Currency\CurrencyDropdownCollection;
use Modules\Currency\App\resources\Admin\Currency\CurrencyResource;

/**
 * Platform-admin (admin-api guard) management of the global ISO 4217 currency
 * catalog. This is the ONLY write surface for currency rows.
 *
 * Currency is platform-level (not tenant-scoped), so the constitution's
 * tenant-isolation rules do not apply here; there is no tenant_id to resolve.
 */
class CurrencyController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CurrencyServiceInterface $currencyService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:currencies.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:currencies.create'])->only(['store']);
        $this->middleware(['permission:currencies.update'])->only(['update', 'activate', 'deactivate']);
        $this->middleware(['permission:currencies.destroy'])->only(['destroy']);
    }

    protected function getService(): CurrencyServiceInterface
    {
        return $this->currencyService;
    }

    protected function resourceClass(): string
    {
        return CurrencyResource::class;
    }

    protected function collectionClass(): string
    {
        return CurrencyCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'code', 'isActive', 'createdBy', 'updatedBy']);
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'code', 'symbol', 'exchange_rate', 'is_active', 'created_at', 'updated_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'createdBy', 'updatedBy'];
    }

    protected function createdMessage(): string
    {
        return __('currency::app.admin.currencies.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('currency::app.admin.currencies.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('currency::app.admin.currencies.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('currency::app.admin.currencies.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive']);
            $selected = ['id', 'code', 'symbol', 'is_active'];
            $data = $this->currencyService->listDropdown(
                filters: $filters,
                selected: $selected,
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new CurrencyDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreCurrencyRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateCurrencyRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->currencyService->deleteOne($id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (CurrencyInUseException $e) {
            return $this->errorResponse([], $e->getMessage(), 409);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function activate(int $id): JsonResponse
    {
        try {
            $this->currencyService->activate($id);

            return $this->messageResponse(
                __('currency::app.admin.currencies.activated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function deactivate(int $id): JsonResponse
    {
        try {
            $this->currencyService->deactivate($id);

            return $this->messageResponse(
                __('currency::app.admin.currencies.deactivated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
