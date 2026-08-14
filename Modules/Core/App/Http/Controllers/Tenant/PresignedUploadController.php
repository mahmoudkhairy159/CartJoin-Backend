<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\Http\Requests\Tenant\PresignedUpload\GeneratePresignedUploadRequest;

class PresignedUploadController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly PresignedUploadServiceInterface $presignedUploadService
    ) {
        // REQ-022-005: tenant-surface mirror — guard + tenant permission.
        $this->middleware('auth:tenant-api');
        $this->middleware(['tenantPermission:uploads.generate'])->only(['generate']);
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
