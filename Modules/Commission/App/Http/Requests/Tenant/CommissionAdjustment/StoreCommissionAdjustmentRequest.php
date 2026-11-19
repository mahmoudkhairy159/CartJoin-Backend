<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\CommissionAdjustment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Commission\App\Enums\CommissionAdjustmentType;

class StoreCommissionAdjustmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $moneyRegex = '/^-?\d+(\.\d{1,2})?$/';

        // System-only types (refund/return) may not be written manually.
        $allowedTypes = array_diff(CommissionAdjustmentType::getValues(), CommissionAdjustmentType::systemOnly());

        return [
            'vendor_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1', Rule::exists('currencies', 'id')],
            'amount' => ['required', 'string', 'regex:'.$moneyRegex, 'not_in:0,0.00,-0.00'],
            'type' => ['required', 'integer', Rule::in($allowedTypes)],
            'reason' => ['nullable', 'string', 'max:2000'],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'order_item_id' => ['nullable', 'integer', 'min:1'],
            'order_item_commission_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'metadata' => ['nullable', 'array'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->has('metadata.idempotency_key')) {
                $validator->errors()->add('metadata.idempotency_key', __('validation.prohibited', ['attribute' => 'metadata.idempotency_key']));
            }

            $type = (int) $this->input('type');
            $requiresReason = in_array($type, [
                CommissionAdjustmentType::CORRECTION->value,
                CommissionAdjustmentType::GOODWILL->value,
                CommissionAdjustmentType::MANUAL->value,
            ], true);

            if ($requiresReason && empty(trim((string) $this->input('reason')))) {
                $validator->errors()->add('reason', __('commission::app.adjustments.not-found'));
            }
        });
    }
}
