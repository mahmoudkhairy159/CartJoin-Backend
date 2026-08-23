<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin\Faq;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Faqs\App\Models\Faq;

class ReorderFaqsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = (int) Faq::query()->find((int) $this->input('ids.0'))?->tenant_id;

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
