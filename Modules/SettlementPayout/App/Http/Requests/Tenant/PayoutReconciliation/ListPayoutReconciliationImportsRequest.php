<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListPayoutReconciliationImportsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
