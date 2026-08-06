<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\MediaUpload\App\Contracts\MediaServiceInterface;
use Modules\MediaUpload\App\Http\Requests\PresignMediaRequest;
use Modules\MediaUpload\App\Http\Requests\RegisterMediaRequest;
use Modules\MediaUpload\App\Http\Resources\MediaResource;

abstract class MediaController extends Controller
{
    use ApiResponseTrait, ResolvesTenantContext;

    public function __construct(protected readonly MediaServiceInterface $mediaService) {}

    public function presign(PresignMediaRequest $request): JsonResponse
    {
        $result = $this->mediaService->presign(
            $this->tenantId(), $request->string('file_name')->toString(),
            $request->string('file_type')->toString(), $request->integer('file_size'),
            $request->string('upload_group_uuid')->toString(), $request->string('model')->toString(),
        );
        return $this->successResponse($result->toArray());
    }

    public function register(RegisterMediaRequest $request): JsonResponse
    {
        $media = $this->mediaService->register(
            $this->tenantId(), $this->vendorId(), $request->string('s3_key')->toString(),
            $request->string('model')->toString(),
        );
        return $this->successResponse(new MediaResource($media), 'Media registered.', 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->mediaService->delete($this->tenantId(), $id, $this->vendorId());
        return $this->messageResponse('Media deleted.');
    }

    protected function tenantId(): int
    {
        $tenantId = $this->resolvedTenantId();
        abort_if($tenantId === null, 404);
        return $tenantId;
    }

    protected function vendorId(): ?int
    {
        return $this->resolvedVendorId();
    }
}
