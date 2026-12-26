<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Vendor\App\Contracts\SellerApplicationsInterface;
use Modules\Vendor\App\Http\Requests\Admin\SellerApplication\ReviewSellerApplicationRequest;
use Modules\Vendor\App\Http\Requests\Platform\SellerApplication\SubmitSellerApplicationRequest;
use Modules\Vendor\App\Http\Requests\Platform\SellerApplication\VerifySellerApplicationRequest;

final class SellerApplicationController
{
    use ApiResponseTrait;

    public function __construct(private readonly SellerApplicationsInterface $applications) {}

    public function submit(SubmitSellerApplicationRequest $request): JsonResponse
    {
        $this->applications->submit($request->validated());

        return $this->successResponse(null, '', 202);
    }

    public function verify(VerifySellerApplicationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->applications->verify($data['email'], $data['code'], $data['password']);

        return $this->successResponse(null);
    }

    public function index(): JsonResponse
    {
        return $this->successResponse($this->applications->pending());
    }

    public function review(ReviewSellerApplicationRequest $request, string $reference): JsonResponse
    {
        $this->applications->review($reference, $request->approved());

        return $this->successResponse(null);
    }
}
