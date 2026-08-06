<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\MediaUpload\App\Contracts\MediaServiceInterface;
use Modules\MediaUpload\App\Http\Requests\QuotaConfigRequest;
use Modules\MediaUpload\App\Http\Resources\MediaResource;

class MediaController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly MediaServiceInterface $mediaService) {}

    public function show(int $id): JsonResponse
    {
        return $this->successResponse(new MediaResource($this->mediaService->findAny($id)));
    }

    public function quotaConfig(QuotaConfigRequest $request): JsonResponse
    {
        $this->mediaService->setQuota($request->integer('tenant_id'), $request->integer('quota_bytes'));
        return $this->messageResponse('Media quota updated.');
    }

    public function quarantine(int $id): JsonResponse
    {
        return $this->successResponse(new MediaResource($this->mediaService->quarantine($id)));
    }
}
