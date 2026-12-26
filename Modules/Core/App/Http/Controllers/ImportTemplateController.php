<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\ImportTemplateServiceInterface;
use Modules\Core\App\Enums\ImportTemplateScope;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

abstract class ImportTemplateController extends Controller
{
    use ApiResponseTrait;

    protected function __construct(
        private readonly ImportTemplateServiceInterface $templates,
        private readonly ImportTemplateScope $scope,
    ) {
        Auth::setDefaultDriver($scope->value);
        $this->middleware('auth:'.$scope->value);
    }

    public function index(): JsonResponse
    {
        try {
            return $this->successResponse($this->templates->catalogue($this->scope));
        } catch (Exception $error) {
            return $this->failure($error);
        }
    }

    public function download(string $key): BinaryFileResponse|JsonResponse
    {
        try {
            $path = $this->templates->path($this->scope, $key);
            if ($path === null) {
                return $this->errorResponse([], __('core::app.import-templates.not-found'), 404);
            }
            if (! is_file($path)) {
                return $this->errorResponse([], __('core::app.import-templates.file-missing'), 404);
            }

            return response()->download($path, basename($path), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $error) {
            return $this->failure($error);
        }
    }

    private function failure(Exception $error): JsonResponse
    {
        report($error);

        return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
    }
}
