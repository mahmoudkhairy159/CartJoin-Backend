<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Storefront\App\Contracts\StockWatchServiceInterface;

final class StockWatchController
{
    use ApiResponseTrait;

    public function __construct(private StockWatchServiceInterface $watches, private TenantContextInterface $context) {}

    public function handle(Request $request, int $variant): JsonResponse
    {
        $tenantId = $this->context->id();
        abort_if($tenantId === null, 404);
        $userId = (int) auth('user-api')->id();
        if (! $request->isMethod('get')) {
            $this->watches->update($tenantId, $userId, $variant, $request->isMethod('put'));
        }

        return $this->successResponse(['watching' => $this->watches->watching($tenantId, $userId, $variant)]);
    }
}
