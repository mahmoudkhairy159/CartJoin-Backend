<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\CommissionRule;

final class BulkCommissionRuleRequest extends CommissionRuleRequest
{
    public function rules(): array
    {
        $fields = $this->fields();
        $rules = [
            'tenant_id' => ['prohibited'],
            'rules' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rules.*' => ['required', 'array:'.implode(',', array_keys($fields))],
        ];
        foreach ($fields as $key => $fieldRules) {
            $rules['rules.*.'.$key] = $fieldRules;
        }

        return $rules;
    }

    protected function scopeRows(): iterable
    {
        $rows = $this->input('rules');
        if (is_array($rows)) {
            foreach ($rows as $index => $row) {
                yield 'rules.'.$index => $row;
            }
        }
    }
}
