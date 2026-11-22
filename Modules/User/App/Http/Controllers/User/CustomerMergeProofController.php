<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\User\App\Contracts\CustomerAccountDispositionInterface;
use Modules\User\App\Http\Requests\User\ProveCustomerMergeRequest;

final class CustomerMergeProofController
{
    use ApiResponseTrait;

    public function __invoke(ProveCustomerMergeRequest $request, CustomerAccountDispositionInterface $accounts): JsonResponse
    {
        $accounts->proveMerge($request->user('user-api'), $request->integer('case_id'),
            $request->integer('surviving_customer_id'), $request->validated('current_password'));

        return $this->successResponse([])->header('Cache-Control', 'no-store');
    }
}
