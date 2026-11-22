<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class StorefrontMaintenanceException extends RuntimeException implements ShouldntReport
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?: __('storefront::app.maintenance.default-message'));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'success' => false,
            'statusCode' => Response::HTTP_SERVICE_UNAVAILABLE,
            'errors' => ['code' => 'storefront_maintenance'],
        ], Response::HTTP_SERVICE_UNAVAILABLE)->header('Cache-Control', 'private, no-store');
    }
}
