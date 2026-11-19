<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Order\App\Contracts\OrderExportServiceInterface;
use Modules\Order\App\Http\Requests\Tenant\Order\ExportOrdersRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class OrderExportController
{
    use ApiResponseTrait;

    public function __construct(private readonly OrderExportServiceInterface $exports, private readonly TenantContextInterface $context) {}

    public function store(ExportOrdersRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->exports->request((int) $this->context->id(), (int) auth('tenant-api')->id(), $request->validated()),
            __('order::app.orders.export-started'),
            $request->isMethod('GET') ? 200 : 202,
        );
    }

    public function show(string $export): JsonResponse
    {
        return $this->successResponse($this->exports->status((int) $this->context->id(), (int) auth('tenant-api')->id(), $export));
    }

    public function download(string $export): BinaryFileResponse
    {
        $file = $this->exports->download((int) $this->context->id(), (int) auth('tenant-api')->id(), $export);

        return response()->download($file, 'orders-'.$export.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
