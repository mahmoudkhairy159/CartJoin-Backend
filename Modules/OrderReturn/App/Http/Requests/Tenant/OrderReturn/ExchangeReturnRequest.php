<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ExchangeReturnRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:1000']];
    }
}
