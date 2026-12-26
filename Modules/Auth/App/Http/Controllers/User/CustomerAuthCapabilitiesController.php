<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\CustomerAuthPolicyInterface;

final class CustomerAuthCapabilitiesController extends Controller
{
    use ApiResponseTrait;

    public function __invoke(CustomerAuthPolicyInterface $policy): JsonResponse
    {
        return $this->successResponse($policy->capabilities())->header('Cache-Control', 'private, no-store');
    }
}
