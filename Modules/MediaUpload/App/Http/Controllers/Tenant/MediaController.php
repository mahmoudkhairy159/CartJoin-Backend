<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Modules\MediaUpload\App\Http\Controllers\MediaController as BaseMediaController;
use Modules\MediaUpload\App\Http\Resources\MediaResource;

class MediaController extends BaseMediaController
{
    public function index(): JsonResponse
    {
        return $this->successResponse(MediaResource::collection($this->mediaService->list($this->tenantId())));
    }

    public function quota(): JsonResponse
    {
        return $this->successResponse($this->mediaService->quota($this->tenantId()));
    }
}
