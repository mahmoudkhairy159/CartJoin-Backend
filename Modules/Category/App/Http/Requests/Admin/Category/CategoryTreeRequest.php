<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests\Admin\Category;

use Illuminate\Foundation\Http\FormRequest;

final class CategoryTreeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ];
    }

    public function tenantId(): int
    {
        return (int) $this->validated('tenant_id');
    }
}
