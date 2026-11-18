<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cart\App\Contracts\CartRecoveryInterface;
use Modules\Cart\App\Http\Requests\Tenant\CartRecovery\RetryCartRecoveryRequest;
use Modules\Cart\App\Http\Resources\Tenant\CartRecoveryResource;

final class CartRecoveryController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly CartRecoveryInterface $recovery, private readonly TenantContextInterface $context) {}

    public function index(Request $request): JsonResponse
    {
        $rows = $this->recovery->listing((int) $this->context->id(), (int) $request->input('per_page', 20));

        return $this->successResponse(['items' => CartRecoveryResource::collection($rows)->resolve(),
            'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total(),
            'enabled' => (bool) config('cart.recovery_enabled', false), 'test_adapter_only' => true]);
    }

    public function retry(RetryCartRecoveryRequest $request, int $work): JsonResponse
    {
        $this->recovery->retry((int) $this->context->id(), $work, (int) auth('tenant-api')->id(), trim($request->validated('reason')));

        return $this->successResponse(['queued_for_recheck' => true]);
    }
}
