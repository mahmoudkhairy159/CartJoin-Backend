<?php

declare(strict_types=1);

namespace Modules\Currency\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\User\UserResourceIndexRequest;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\resources\User\Currency\CurrencyCollection;
use Modules\Currency\App\resources\User\Currency\CurrencyResource;

/**
 * Storefront-facing (user-api guard) read-only access to the global currency
 * catalog.
 *
 * Customers see only active currencies and their display fields. Currency is
 * global reference data, so there is no tenant scope to apply.
 */
class CurrencyController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CurrencyServiceInterface $currencyService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        // Public read-only reference data: the header currency picker needs
        // the list before sign-in (guests browse the storefront).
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

    public const INDEX_FILTERS = ['search', 'code'];

    protected function indexFilters(Request $request): array
    {
        // Storefront only ever sees active currencies.
        return array_merge(
            parent::indexFilters($request),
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
        return __('currency::app.tenant.currencies.not-found');
    }

    public function index(UserResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }
}
