<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Http\Controllers\Admin\ImportTemplateController as AdminImportTemplateController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportTemplateController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct()
    {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:import-templates.show'])->only(['index', 'download']);
    }

    /**
     * List all available import templates for tenant admins.
     */
    public function index()
    {
        try {
            $templates = collect(AdminImportTemplateController::TENANT_TEMPLATES)->map(function (string $filename, string $key) {
                return [
                    'key' => $key,
                    'name' => str_replace('-', ' ', ucwords($key, '-')),
                    'filename' => $filename,
                    'download_url' => route('tenant-api.import-templates.download', $key),
                ];
            })->values();

            return $this->successResponse($templates);
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Download a specific tenant import template by key.
     */
    public function download(string $key): BinaryFileResponse|JsonResponse
    {
        try {
            if (! array_key_exists($key, AdminImportTemplateController::TENANT_TEMPLATES)) {
                return $this->errorResponse(
                    [],
                    __('core::app.import-templates.not-found'),
                    404
                );
            }

            $filename = AdminImportTemplateController::TENANT_TEMPLATES[$key];
            $path = public_path('import-templates/'.$filename);

            if (! file_exists($path)) {
                return $this->errorResponse(
                    [],
                    __('core::app.import-templates.file-missing'),
                    404
                );
            }

            // Use only the base filename for download name (no path separators)
            $downloadName = basename($filename);

            return response()->download($path, $downloadName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
