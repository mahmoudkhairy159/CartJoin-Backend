<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\BostaRemittanceServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\BostaRemittanceImportRequest;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ListBostaRemittancesRequest;
use Modules\ShippingProvider\App\Http\Resources\BostaRemittanceLineResource;

final readonly class BostaRemittanceController
{
    use ApiResponseTrait;

    public function __construct(private BostaRemittanceServiceInterface $remittances) {}

    public function index(ListBostaRemittancesRequest $request): JsonResponse
    {
        $actor = auth('tenant-api')->user();
        $page = $this->remittances->list($actor, $request->pageSize(), $request->lineId());

        return $this->successResponse([
            'items' => BostaRemittanceLineResource::collection($page->items()),
            'bindings' => $this->remittances->bindings($actor),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(), 'total' => $page->total(),
                'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    public function import(BostaRemittanceImportRequest $request): JsonResponse
    {
        $rows = $this->remittances->import(auth('tenant-api')->user(), (int) $request->validated('binding_id'), $request->validated('rows'));

        return $this->successResponse(array_map(fn (array $result) => [
            ...BostaRemittanceLineResource::make($result['line'])->resolve($request),
            'replayed' => $result['replayed'],
        ], $rows));
    }

    public function retry(int $line): JsonResponse
    {
        return $this->successResponse(BostaRemittanceLineResource::make($this->remittances->retry(auth('tenant-api')->user(), $line)));
    }
}
