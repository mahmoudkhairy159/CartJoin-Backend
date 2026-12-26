<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests\Admin\Category;

use Modules\Category\App\Http\Requests\CategoryTreeQueryRequest;

final class CategoryTreeRequest extends CategoryTreeQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ];
    }

    public function tenantId(): int
    {
        return (int) $this->validated('tenant_id');
    }
}
