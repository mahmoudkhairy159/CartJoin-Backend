<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\User\App\Contracts\CustomerDuplicateCaseServiceInterface;
use Modules\User\App\Http\Requests\Admin\PreviewDuplicateCustomersRequest;

final class CustomerDuplicateCaseController
{
    use ApiResponseTrait;

    public function __invoke(PreviewDuplicateCustomersRequest $request, CustomerDuplicateCaseServiceInterface $cases): JsonResponse
    {
        return $this->successResponse($cases->preview(
            $request->integer('first_customer_id'),
            $request->integer('second_customer_id'),
            $request->user('admin-api'),
        ))->header('Cache-Control', 'no-store');
    }
}
