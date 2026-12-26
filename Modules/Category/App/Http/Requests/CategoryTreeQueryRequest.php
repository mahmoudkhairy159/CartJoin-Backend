<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Category\App\Contracts\CategoryServiceInterface;

class CategoryTreeQueryRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]),
            'parent_id' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function parentId(): ?int
    {
        return (int) $this->validated('parent_id') ?: null;
    }

    protected function failedValidation(Validator $validator): void
    {
        // A valid parent outside the visible tree must still fail as missing
        // when the same request contains invalid pagination.
        $errors = $validator->errors();
        if (! $errors->has('parent_id') && ! $errors->has('tenant_id')) {
            $data = $this->validationData();
            $parentId = (int) ($data['parent_id'] ?? 0);
            if ($parentId > 0) {
                $tenantId = $this->routeIs('admin-api.*')
                    ? (int) $data['tenant_id']
                    : (int) $this->container->make(TenantContextInterface::class)->id();
                $parent = $this->container->make(CategoryServiceInterface::class)
                    ->findOneByIdForTenant($parentId, $tenantId);
                abort_if($this->routeIs('user-api.*', 'vendor-api.*') && ! $parent->is_active, 404);
            }
        }

        parent::failedValidation($validator);
    }
}
