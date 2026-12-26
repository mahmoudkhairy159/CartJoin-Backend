<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests;

use Closure;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListExportOperationsRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return [
            'status' => $this->query('status'),
            // Laravel's cursor paginator reads input(), including a JSON request body.
            'cursor' => $this->input('cursor'),
        ];
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['queued', 'processing', 'ready', 'failed', 'cancelling', 'cancelled', 'expired'])],
            'cursor' => ['bail', 'nullable', 'string', 'max:512', static function (string $attribute, string $value, Closure $fail): void {
                // History uses orderByDesc('id'). Reject incomplete cursors before Laravel attempts to read their keys.
                $cursor = json_decode(base64_decode(strtr($value, '-_', '+/'), true) ?: '', true);
                if (! is_bool($cursor['_pointsToNextItems'] ?? null)
                    || ! is_int($cursor['id'] ?? null) || $cursor['id'] < 1) {
                    $fail(__('validation.in', ['attribute' => $attribute]));
                }
            }],
        ];
    }
}
