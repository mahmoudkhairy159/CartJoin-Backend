<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Admin\CommissionAdjustment;

use Modules\Commission\App\Http\Requests\ManualAdjustmentRequest;

final class StoreCommissionAdjustmentRequest extends ManualAdjustmentRequest
{
    public function authorize(): bool
    {
        return $this->user('admin-api') !== null;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tenant_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required_without:metadata.idempotency_key', 'nullable', 'string', 'max:64'],
            // Existing Admin versions send the key here.
            'metadata.idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $key = $this->input('idempotency_key');
            $legacy = $this->input('metadata.idempotency_key');
            if ($key !== null && $legacy !== null && $key !== $legacy) {
                $validator->errors()->add('idempotency_key', __('commission::app.adjustments.request-conflict'));
            }
        });
    }
}
