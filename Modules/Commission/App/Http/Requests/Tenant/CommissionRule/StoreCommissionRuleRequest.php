<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\CommissionRule;

class StoreCommissionRuleRequest extends CommissionRuleRequest
{
    public function rules(): array
    {
        return $this->fields();
    }
}
