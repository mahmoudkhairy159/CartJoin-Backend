<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\CommissionRule;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleType;

abstract class CommissionRuleRequest extends BaseFormRequest
{
    protected function fields(bool $partial = false): array
    {
        $term = $partial ? 'sometimes' : 'required';
        $optional = $partial ? 'sometimes' : 'nullable';
        $money = ['string', 'regex:/\A[0-9]+(?:\.[0-9]{1,2})?\z/'];

        return [
            'tenant_id' => ['prohibited'],
            'vendor_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'currency_id' => ['nullable', 'integer', 'min:1'],
            'type' => [$term, Rule::in(CommissionRuleType::getValues())],
            'value' => [$term, ...$money],
            'fixed_amount' => ['nullable', ...$money],
            'minimum_amount' => ['nullable', ...$money],
            'priority' => [$optional, 'integer', 'min:0', 'max:2147483647'],
            'status' => [$optional, Rule::in(CommissionRuleStatus::getValues())],
            'effective_from' => ['nullable', 'string', 'max:25'],
            'effective_until' => ['nullable', 'string', 'max:25'],
            'replaces_rule_id' => $partial ? ['prohibited'] : ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            foreach ($this->scopeRows() as $key => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $scopes = array_filter([$row['vendor_id'] ?? null, $row['product_id'] ?? null, $row['category_id'] ?? null]);
                if (count($scopes) > 1) {
                    $validator->errors()->add($key === '' ? 'scope' : "{$key}.scope",
                        __('commission::app.errors.invalid-tenant-relationship', ['model' => 'commission_rule_scope']));
                }
            }
        });
    }

    protected function scopeRows(): iterable
    {
        yield '' => $this->all();
    }
}
