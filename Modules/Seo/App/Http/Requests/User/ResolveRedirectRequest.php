<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\User;

use App\Support\FilterKeys;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Seo\App\Support\RedirectUrl;
use Modules\Seo\App\Support\SeoTenantResolver;

final class ResolveRedirectRequest extends BaseFormRequest
{
    use ApiResponseTrait;

    private int $storeId;

    public function authorize(): bool
    {
        $tenantId = app(SeoTenantResolver::class)->resolve($this);
        if ($tenantId === null) {
            throw new HttpResponseException($this->privateResponse(
                $this->errorResponse(message: __('seo::app.errors.not-found'), statusCode: 404),
            ));
        }

        $this->storeId = $tenantId;

        return true;
    }

    public function validationData(): array
    {
        $data = FilterKeys::normalize($this->query());
        if (is_string($data['record_miss'] ?? null)) {
            $value = $data['record_miss'];
            $data['record_miss'] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            'path' => ['bail', 'required', 'string', static function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 8192 || RedirectUrl::relative($value) === null) {
                    $fail(__('seo::app.errors.invalid-redirect-source'));
                }
            }],
            'record_miss' => ['sometimes', 'boolean'],
        ];
    }

    public function storeId(): int
    {
        return $this->storeId;
    }

    public function privateResponse(JsonResponse $response): JsonResponse
    {
        app(SeoTenantResolver::class)->cacheByHost($this, $response);
        $response->setVary('Accept-Language', false);

        return $response->header('Cache-Control', 'private, no-store');
    }

    protected function failedValidation(Validator $validator): void
    {
        $message = $validator->errors()->has('path')
            ? __('seo::app.errors.invalid-redirect-source')
            : __('basemodule::app.validation-error-message');
        throw new HttpResponseException($this->privateResponse(
            $this->errorResponse($validator->errors()->toArray(), $message, 422),
        ));
    }
}
