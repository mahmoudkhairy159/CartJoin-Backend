<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\User\App\Contracts\CustomerDataExportInterface;
use Modules\User\App\Http\Requests\User\RequestCustomerDataExport;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CustomerDataExportController
{
    use ApiResponseTrait;

    public function __construct(private readonly CustomerDataExportInterface $exports) {}

    public function store(RequestCustomerDataExport $request): JsonResponse
    {
        return $this->successResponse($this->exports->request(
            $request->user('user-api'), $request->validated('current_password'),
        ), statusCode: 202)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): JsonResponse
    {
        return $this->successResponse($this->exports->status($request->user('user-api')))
            ->header('Cache-Control', 'no-store');
    }

    public function download(Request $request, string $id): StreamedResponse
    {
        return $this->exports->download($request->user('user-api'), $id);
    }
}
