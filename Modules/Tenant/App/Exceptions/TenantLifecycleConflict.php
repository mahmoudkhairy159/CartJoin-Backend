<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class TenantLifecycleConflict extends RuntimeException
{
    public function __construct(private readonly string $reasonCode, private readonly array $context = [])
    {
        parent::__construct(__('tenant::app.lifecycle.'.$reasonCode));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'statusCode' => 409,
            'message' => $this->getMessage(),
            'errors' => ['code' => $this->reasonCode, ...$this->context],
        ], 409);
    }
}
