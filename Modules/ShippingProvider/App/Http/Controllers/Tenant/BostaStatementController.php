<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\BostaStatementServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\BostaStatementImportRequest;

final readonly class BostaStatementController
{
    use ApiResponseTrait;

    public function __construct(private BostaStatementServiceInterface $statements) {}

    public function preview(BostaStatementImportRequest $request): JsonResponse
    {
        return $this->successResponse($this->statements->preview(auth('tenant-api')->user(),
            (int) $request->validated('binding_id'), $request->validated('statement_reference'), $request->validated('rows')));
    }

    public function import(BostaStatementImportRequest $request): JsonResponse
    {
        return $this->successResponse($this->statements->import(auth('tenant-api')->user(),
            (int) $request->validated('binding_id'), $request->validated('statement_reference'), $request->validated('rows')));
    }

    public function recheck(int $batch): JsonResponse
    {
        return $this->successResponse($this->statements->recheck(auth('tenant-api')->user(), $batch));
    }
}
