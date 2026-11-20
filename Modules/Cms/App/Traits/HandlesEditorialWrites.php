<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

trait HandlesEditorialWrites
{
    protected function editorialResponse(callable $action, string $message, int $status = 200): JsonResponse
    {
        try {
            $action();

            return $this->messageResponse($message, true, $status);
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), $exception->getMessage(), 422);
        } catch (ConflictHttpException $exception) {
            return $this->errorResponse([], $exception->getMessage(), 409);
        } catch (Exception $exception) {
            return $this->handleNotFoundException($exception);
        }
    }
}
