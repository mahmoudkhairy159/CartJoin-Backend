<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\CommissionRule;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleType;

class StoreCommissionRuleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $moneyRegex = '/^\d+(\.\d{1,2})?$/';

        return [
            'vendor_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['required', Rule::in(CommissionRuleType::getValues())],
            'value' => ['required', 'string', 'regex:'.$moneyRegex],
            'priority' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', Rule::in(CommissionRuleStatus::getValues())],
        ];
    }

    /**
     * Exactly one of the scope columns may be set, or none (tenant-wide).
     * The service enforces same-tenant existence; here we only prevent the
     * invalid multi-scope combination.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $scopes = array_filter([
                $this->input('vendor_id'),
                $this->input('product_id'),
                $this->input('category_id'),
            ]);

            if (count($scopes) > 1) {
                $validator->errors()->add('scope', __('commission::app.errors.invalid-tenant-relationship', ['model' => 'commission_rule_scope']));
            }
        });
    }
}
