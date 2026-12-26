<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Requests\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Search\App\Http\Requests\QueryLogRequest;

final class ListQueryLogRequest extends QueryLogRequest
{
    use ApiResponseTrait;

    public function authorize(): bool
    {
        $tenantId = app(TenantContextInterface::class)->id();
        foreach (['tenantId', 'tenant_id'] as $key) {
            $selected = $this->query($key);
            if ($tenantId === null || (is_numeric($selected) && (int) $selected !== $tenantId)) {
                throw new HttpResponseException($this->errorResponse([], __('basemodule::app.not-found'), 404));
            }
        }

        return true;
    }

    public function filters(): array
    {
        $filters = parent::filters();
        unset($filters['tenantId']);

        return $filters;
    }
}
