<?php

declare(strict_types=1);

namespace Modules\Currency\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\resources\Vendor\Currency\CurrencyCollection;
use Modules\Currency\App\resources\Vendor\Currency\CurrencyResource;

/**
 * Vendor-admin (vendor-api guard) read-only access to the global currency
 * catalog for pricing/FX context. Vendors never mutate currency rows.
 */
class CurrencyController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CurrencyServiceInterface $currencyService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:currencies.show'])->only(['index', 'show']);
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
        // Vendors only ever see active currencies.
        return array_merge(
            $request->only(['search', 'code']),
            ['isActive' => 1],
        );
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['translations'];
    }

    protected function notFoundMessage(): string
    {
        return __('currency::app.vendor.currencies.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }
}
