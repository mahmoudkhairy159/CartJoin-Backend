<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests;

use Illuminate\Validation\ValidationException;
use Modules\Reports\App\Support\MerchantLifecyclePeriod;

final class MerchantLifecycleRequest extends SnapshotScopeRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'from_month' => ['sometimes', 'date_format:Y-m'], 'to_month' => ['sometimes', 'date_format:Y-m'],
            'vendor_id' => ['prohibited'], 'user_id' => ['prohibited']];
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            try {
                MerchantLifecyclePeriod::fromInput($this->only(['from_month', 'to_month']));
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        });
    }
}
