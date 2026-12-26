<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class PlatformScopeRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin-api') !== null;
    }

    public function rules(): array
    {
        // An omitted scope selects every eligible tenant. Never discard a supplied selector.
        return [
            'tenant_id' => ['sometimes', 'required', 'integer', 'min:1', 'prohibits:tenantId'],
            'tenantId' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }

    public function tenantId(): ?int
    {
        $value = $this->validated('tenant_id') ?? $this->validated('tenantId');

        return $value === null ? null : (int) $value;
    }
}
