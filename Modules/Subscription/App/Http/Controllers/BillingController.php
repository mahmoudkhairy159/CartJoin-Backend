<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

abstract class BillingController extends Controller
{
    use ApiResponseTrait;

    protected function execute(callable $operation, int $status = 200): JsonResponse
    {
        try {
            return $this->successResponse($operation(), __('subscription::app.success'), $status);
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (UniqueConstraintViolationException) {
            return $this->errorResponse([], __('subscription::app.conflict'), 409);
        } catch (\Throwable $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
