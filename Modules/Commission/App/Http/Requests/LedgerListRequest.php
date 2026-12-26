<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests;

use Illuminate\Support\Str;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class LedgerListRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user(static::GUARD) !== null;
    }

    protected function prepareForValidation(): void
    {
        // Existing links also use snake_case. Never derive the workspace from a filter.
        foreach ($this->query() as $key => $value) {
            $camel = Str::camel((string) $key);
            if ($camel !== $key && ! $this->has($camel)) {
                $this->merge([$camel => $value]);
            }
        }
    }

    protected function commonRules(): array
    {
        $id = ['sometimes', 'integer', 'min:1'];

        return [
            'page' => $id,
            'per_page' => $id,
            'search' => ['nullable', 'string', 'max:255'],
            'tenantId' => $id,
            'vendorId' => $id,
            'currencyId' => $id,
            'orderId' => $id,
            'orderItemId' => $id,
        ];
    }

    protected function rangeRules(): array
    {
        return [
            'dateRange' => ['sometimes', 'array', 'list', 'size:2'],
            'dateRange.*' => ['required', 'date'],
            'amountRange' => ['sometimes', 'array', 'list', 'size:2'],
            'amountRange.*' => ['required', 'numeric'],
        ];
    }
}
