<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Admin\CommissionAdjustment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Commission\App\Enums\CommissionAdjustmentType;

/**
 * Admin variant — explicitly carries tenant_id (platform admin may act
 * across tenants according to platform permissions).
 */
class StoreCommissionAdjustmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $moneyRegex = '/^-?\d+(\.\d{1,2})?$/';
        $allowedTypes = array_diff(CommissionAdjustmentType::getValues(), CommissionAdjustmentType::systemOnly());

        return [
            'tenant_id' => ['required', 'integer', 'min:1'],
            'vendor_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'string', 'regex:'.$moneyRegex, 'not_in:0,0.00,-0.00'],
            'type' => ['required', 'integer', Rule::in($allowedTypes)],
            'reason' => ['nullable', 'string', 'max:2000'],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'order_item_id' => ['nullable', 'integer', 'min:1'],
            'order_item_commission_id' => ['nullable', 'integer', 'min:1'],
            'metadata' => ['nullable', 'array'],
            // Client-generated submission id. When present it makes the write
            // idempotent: a retry after a timeout returns the original row
            // (200) instead of moving the money a second time.
            'metadata.idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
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
