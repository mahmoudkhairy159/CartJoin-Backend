<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Tenant\Faq;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ReorderFaqsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'exists:faqs,id'],
        ];
    }
}
