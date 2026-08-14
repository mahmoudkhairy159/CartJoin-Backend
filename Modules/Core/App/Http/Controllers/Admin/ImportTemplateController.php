<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportTemplateController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    private const TEMPLATES = [
        'users' => 'import-users.xlsx',
        'admins' => 'import-admins.xlsx',
        'tenants' => 'import-tenant.xlsx',
        'tenant-admins' => 'import-tenant-admins.xlsx',
    ];

    public const TENANT_TEMPLATES = [
        'users' => 'tenant/import-users.xlsx',
        'tenant-admins' => 'tenant/import-tenant-admins.xlsx',
    ];

    public function __construct()
    {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:import-templates.show'])->only(['index', 'download']);
    }

    /**
     * List all available import templates.
     */
    public function index()
    {
        try {
            $templates = collect(self::TEMPLATES)->map(function (string $filename, string $key) {
                return [
                    'key' => $key,
                    'name' => str_replace('-', ' ', ucwords($key, '-')),
                    'filename' => $filename,
                    'download_url' => route('admin-api.import-templates.download', $key),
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
     * Download a specific import template by key.
     */
    public function download(string $key): BinaryFileResponse|JsonResponse
    {
        try {
            if (! array_key_exists($key, self::TEMPLATES)) {
                return $this->errorResponse(
                    [],
                    __('core::app.import-templates.not-found'),
                    404
                );
            }

            $filename = self::TEMPLATES[$key];
            $path = public_path('import-templates/'.$filename);

            if (! file_exists($path)) {
                return $this->errorResponse(
                    [],
                    __('core::app.import-templates.file-missing'),
                    404
                );
            }

            return response()->download($path, $filename, [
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
