<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\Http\Requests\Vendor\PresignedUpload\GeneratePresignedUploadRequest;

/**
 * Vendor surface (guard: vendor-api) for generating presigned S3 upload URLs.
 *
 * REQ-062-004: a vendor admin can generate presigned upload URLs (single +
 * batch) through the vendor-api surface, gated by vendor.uploads.generate.
 * Returns the same payload shape as the admin/tenant/user surfaces. Reuses
 * the existing generic S3 key shape (vendor-scoped key namespacing is a
 * deferred follow-up per spec Clarifications Q2).
 */
class PresignedUploadController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        private readonly PresignedUploadServiceInterface $presignedUploadService
    ) {
        $this->guard = 'vendor-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:vendor-api');
        $this->middleware(['vendorPermission:vendor.uploads.generate'])->only(['generate']);
    }

    public function generate(GeneratePresignedUploadRequest $request): JsonResponse
    {
        try {
            $uploadGroupUuid = $request->input('upload_group_uuid');
            $modelName = $request->input('model');
            $files = $request->input('files');

            if ($files && is_array($files)) {
                $result = $this->presignedUploadService->generateBatch(
                    $files,
                    $uploadGroupUuid,
                    $modelName
                );

                return $this->successResponse([
                    'files' => array_map(fn ($file) => $file->toArray(), $result['files']),
                    'expires_at' => $result['expires_at']->toIso8601String(),
                    'count' => $result['count'],
                ]);
            }

            $result = $this->presignedUploadService->generateSingle(
                $request->input('file_name'),
                $request->input('file_type'),
                $uploadGroupUuid,
                $modelName,
                (int) $request->input('file_size')
            );

            return $this->successResponse($result->toArray());
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [],
                'Invalid upload request',
                400
            );
        } catch (\Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                'Failed to generate pre-signed upload URL(s)',
                500
            );
        }
    }
}
