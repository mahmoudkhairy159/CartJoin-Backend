<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementException;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReviewAction;

final class ReviewSettlementFinanceExceptionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(array_map(fn ($action) => $action->key(), SettlementExceptionReviewAction::cases()))],
            'note' => ['required', 'string', 'max:1000'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
