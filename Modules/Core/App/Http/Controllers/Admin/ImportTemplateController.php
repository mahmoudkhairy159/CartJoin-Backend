<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportTemplateController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    private const TEMPLATES = [
        'users' => 'import-users.xlsx',
        'drivers' => 'import-drivers.xlsx',
        'admins' => 'import-admins.xlsx',
        'tenants' => 'import-tenant.xlsx',
        'tenant-admins' => 'import-tenant-admins.xlsx',
        'vehicles' => 'import-vehicles.xlsx',
        'vehicle-catalog' => 'import-vehicle-catalog.xlsx',
        'vehicle-brands' => 'import-vehicle-brands.xlsx',
        'vehicle-models' => 'import-vehicle-models.xlsx',
        'vehicle-model-types' => 'import-vehicle-model-types.xlsx',
        'service-centers' => 'import-service-centers.xlsx',
        'gas-stations' => 'import-gas-stations.xlsx',
        'fuel-brands' => 'import-fuel-brands.xlsx',
        'car-washes' => 'import-car-washes.xlsx',
        'offices' => 'import-offices.xlsx',
        'tenant-routes' => 'import-tenant-routes.xlsx',
        'special-trip-requests' => 'import-special-trip-requests.xlsx',
        'dynamic-trip-requests' => 'import-dynamic-trip-requests.xlsx',
        'trips' => 'import-trips.xlsx',
        'route-shifts' => 'import-route-shifts.xlsx',
    ];

    public const TENANT_TEMPLATES = [
        'riders' => 'tenant/import-riders.xlsx',
        'tenant-admins' => 'tenant/import-tenant-admins.xlsx',
        'special-trip-requests' => 'tenant/import-special-trip-requests.xlsx',
        'dynamic-trip-requests' => 'tenant/import-dynamic-trip-requests.xlsx',
    ];

    public function __construct()
    {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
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
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Download a specific import template by key.
     */
    public function download(string $key): BinaryFileResponse|\Illuminate\Http\JsonResponse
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
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
