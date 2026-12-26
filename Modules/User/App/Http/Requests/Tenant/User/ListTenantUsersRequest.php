<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Tenant\User;

use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;

final class ListTenantUsersRequest extends TenantResourceIndexRequest
{
    use ApiResponseTrait;
    use ResolvesTenantContext;

    public function authorize(): bool
    {
        $tenantId = $this->resolvedTenantId();

        return $tenantId !== null && (int) $this->route('tenantId') === $tenantId;
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException($this->errorResponse([], __('basemodule::app.not-found'), 404));
    }
}
