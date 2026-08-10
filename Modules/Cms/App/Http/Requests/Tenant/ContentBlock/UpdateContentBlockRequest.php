<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\ContentBlock;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Enums\ContentBlockType;

class UpdateContentBlockRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [
            'key' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:_[a-z0-9]+)*$/',
                Rule::unique('content_blocks', 'key')
                    ->where('tenant_id', $this->resolvedTenantId())
                    ->ignore($this->route('id')),
            ],
            'type' => ['nullable', 'integer', Rule::in(ContentBlockType::getValues())],
            'is_active' => ['nullable', 'in:0,1'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.content'] = ['nullable', 'string'];
        }

        return $rules;
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
