<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Operations;

use Illuminate\Validation\Rule;
use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class GiftCardCaseCommandRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'version' => ['required', 'integer', 'min:1'],
            'assignee_id' => ['sometimes', 'integer', 'min:1'],
            'reason' => [
                Rule::requiredIf(in_array($this->route('action'), ['resolve', 'dismiss', 'hold', 'release'], true)),
                'nullable', 'string', 'max:500',
                'not_regex:/\bGC(?:[-\s]?[A-F0-9]){24}\b/i',
            ],
        ];
    }
}
