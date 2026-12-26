<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests;

use Illuminate\Validation\ValidationException;
use Modules\Reports\App\Support\CohortPeriod;

final class CustomerCohortRequest extends SnapshotScopeRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'period' => ['sometimes', 'in:monthly'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d']];
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            try {
                CohortPeriod::fromInput($this->only(['period', 'from', 'to']));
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
