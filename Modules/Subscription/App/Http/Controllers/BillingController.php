<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Exceptions\OfferUnavailableException;

abstract class BillingController extends Controller
{
    use ApiResponseTrait;

    protected function planFilters(Request $request): array
    {
        $filters = [];
        foreach (['search' => 100, 'slug' => 100, 'currency_code' => 3] as $key => $maxLength) {
            $value = $request->query($key);
            if (is_string($value) && trim($value) !== '') {
                $filters[$key] = mb_substr(trim($value), 0, $maxLength);
            }
        }
        if (($id = $request->integer('id')) > 0) {
            $filters['id'] = $id;
        }
        foreach (['marketplace_enabled', 'is_active', 'is_published', 'is_test'] as $key) {
            if ($request->has($key)) {
                $filters[$key] = (int) $request->boolean($key);
            }
        }

        return $filters;
    }

    /** @param class-string<JsonResource> $resource */
    protected function planPage(LengthAwarePaginator $page, string $resource): array
    {
        return ['data' => $resource::collection($page->items()), 'pagination' => ApiPagination::metadata($page)];
    }

    protected function execute(callable $operation, int $status = 200): JsonResponse
    {
        try {
            return $this->successResponse($operation(), __('subscription::app.success'), $status);
        } catch (OfferUnavailableException $e) {
            return $this->errorResponse(['plan_id' => [$e->getMessage()], 'code' => OfferUnavailableException::CODE], $e->getMessage(), 422);
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        } catch (AuthorizationException) {
            return $this->errorResponse([], __('subscription::notices.forbidden'), 403);
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (UniqueConstraintViolationException) {
            return $this->errorResponse([], __('subscription::app.conflict'), 409);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $this->errorResponse([], $e->getMessage() ?: __('basemodule::app.something-went-wrong'), $e->getStatusCode());
        } catch (\Throwable $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
