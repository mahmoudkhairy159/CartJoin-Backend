<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class CashbackPolicyRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'currency_id' => ['required', 'integer', Rule::exists('currencies', 'id')->where('is_active', 1)],
            'basis_points' => [$this->isMethod('put') ? 'required' : 'prohibited', 'integer', 'between:0,10000'],
        ];
    }
}
