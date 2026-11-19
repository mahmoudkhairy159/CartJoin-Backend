<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Contracts\ManageContractCatalogInterface;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\SaveContractCatalogRequest;

final class ContractCatalogController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly ManageContractCatalogInterface $catalog) {}

    public function index(): JsonResponse
    {
        return $this->successResponse($this->catalog->overview())->header('Cache-Control', 'private, no-store');
    }

    public function store(SaveContractCatalogRequest $request, string $kind): JsonResponse
    {
        try {
            return $this->successResponse($this->catalog->save($kind, $request->validated()));
        } catch (ValidationException $error) {
            return $this->errorResponse($error->errors(), __('basemodule::app.validation-error-message'), 422);
        }
    }

    public function destroy(string $kind, int $id): JsonResponse
    {
        $this->catalog->remove($kind, $id);

        return $this->successResponse([]);
    }
}
