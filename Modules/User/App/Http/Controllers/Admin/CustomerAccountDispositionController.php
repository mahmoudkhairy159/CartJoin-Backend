<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\User\App\Contracts\CustomerAccountDispositionInterface;
use Modules\User\App\Http\Requests\Admin\ConfirmCustomerDispositionRequest;

final class CustomerAccountDispositionController
{
    use ApiResponseTrait;

    public function __construct(private readonly CustomerAccountDispositionInterface $accounts) {}

    public function erase(ConfirmCustomerDispositionRequest $request, int $id): JsonResponse
    {
        $this->accounts->erase($id, $request->user('admin-api'));

        return $this->successResponse([]);
    }

    public function merge(ConfirmCustomerDispositionRequest $request, int $case): JsonResponse
    {
        $this->accounts->merge($case, $request->user('admin-api'));

        return $this->successResponse([]);
    }
}
