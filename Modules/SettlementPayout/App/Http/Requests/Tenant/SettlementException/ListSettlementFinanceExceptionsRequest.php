<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementException;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SettlementPayout\App\Enums\SettlementExceptionStatus;

final class ListSettlementFinanceExceptionsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => ['sometimes', 'integer', 'min:1'],
            'currency_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'string', Rule::in(array_map(fn ($status) => $status->key(), SettlementExceptionStatus::cases()))],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
