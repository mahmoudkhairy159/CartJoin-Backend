<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class SearchAnalyticsRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'tenantId' => ['sometimes', 'integer', 'min:1'],
            'source' => ['sometimes', 'in:shop,search'],
        ];
    }
}
