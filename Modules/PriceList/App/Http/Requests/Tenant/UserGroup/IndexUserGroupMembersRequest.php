<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\UserGroup;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\PriceList\App\Contracts\UserGroupServiceInterface;

final class IndexUserGroupMembersRequest extends ListQueryRequest
{
    use ApiResponseTrait;

    public function authorize(): bool
    {
        $tenantId = $this->container->make(TenantContextInterface::class)->id();
        if ($tenantId === null) {
            return false;
        }

        try {
            $group = $this->container->make(UserGroupServiceInterface::class)
                ->findOneById((int) $this->route('id'), [], ['id', 'tenant_id']);

            return (int) $group->tenant_id === $tenantId;
        } catch (ModelNotFoundException) {
            return false;
        }
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException($this->errorResponse([], __('basemodule::app.not-found'), 404));
    }

    public function rules(): array
    {
        return array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]);
    }

    public function perPage(): int
    {
        return ApiPagination::limit($this->validated('per_page'));
    }
}
