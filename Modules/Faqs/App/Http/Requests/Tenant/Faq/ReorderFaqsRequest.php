<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Tenant\Faq;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ReorderFaqsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => [
                'required',
                'integer',
                // A repeated id would claim two positions in the order it defines.
                'distinct',
                Rule::exists('faqs', 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }
}
